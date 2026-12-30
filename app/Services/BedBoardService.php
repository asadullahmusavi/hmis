<?php
declare(strict_types=1);

namespace App\Services;

use App\Support\{Auth, Audit, Database, ValidationException};

/**
 * Read model for the operational bed board.
 *
 * Occupancy is derived from the unique current admission assignment, not the
 * physical bed's "available" status. This distinction avoids displaying an
 * occupied bed as a destination. Patient identity is only fetched for roles
 * permitted to see both admission and patient records.
 */
final class BedBoardService
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::get();
    }

    public function snapshot(): array
    {
        Auth::require('beds.view');
        $canSeeAdmission = Auth::can('admissions.view');
        $canSeePatient = $canSeeAdmission && Auth::can('patients.view');

        $wards = $this->db->all(
            'SELECT id, name, floor FROM wards ORDER BY name, id'
        );

        $fields = 'b.id, b.label, b.ward_id, b.status AS operational_status,
            b.record_version AS bed_version,
            CASE WHEN a.id IS NULL THEN 0 ELSE 1 END AS assigned';
        if ($canSeeAdmission) {
            $fields .= ', a.id AS admission_id, a.status AS admission_status,
                a.record_version AS admission_version, a.admitted_at';
        }
        if ($canSeePatient) {
            $fields .= ', p.name AS patient_name, p.mrn AS patient_mrn';
        }

        // Do not fetch patient details at all for capacity-only roles.
        $sql = 'SELECT '.$fields.' FROM beds b
            LEFT JOIN admissions a ON a.current_bed_id = b.id';
        if ($canSeePatient) {
            $sql .= ' LEFT JOIN patients p ON p.id = a.patient_id';
        }
        $sql .= ' ORDER BY b.ward_id, b.label, b.id';

        $beds = $this->db->all($sql);
        $counts = ['total'=>0, 'available'=>0, 'occupied'=>0,
            'cleaning'=>0, 'out_of_service'=>0, 'unavailable'=>0];
        $byWard = [];

        foreach ($beds as &$bed) {
            $bed['id'] = (int)$bed['id'];
            $bed['ward_id'] = (int)$bed['ward_id'];
            $bed['state'] = $this->state($bed);
            $counts['total']++;
            $counts[$bed['state']]++;
            $byWard[$bed['ward_id']][] = $bed;
        }
        unset($bed);

        Audit::log('view', 'bed_board');

        return [
            'wards' => $wards,
            'beds' => $beds,
            'byWard' => $byWard,
            'counts' => $counts,
            'canSeeAdmission' => $canSeeAdmission,
            'canSeePatient' => $canSeePatient,
            'canTransfer' => $canSeeAdmission && $canSeePatient && Auth::can('admissions.write'),
            'canEditBed' => Auth::can('beds.write'),
        ];
    }

    private function state(array $bed): string
    {
        if ((int)$bed['assigned'] === 1) {
            return 'occupied';
        }

        // Unknown operational states are never treated as available.
        return match ($bed['operational_status']) {
            'available' => 'available',
            'cleaning' => 'cleaning',
            'out_of_service' => 'out_of_service',
            default => 'unavailable',
        };
    }

    public function selection(array $snapshot, int $admissionId, int $bedId): array
    {
        if (!$snapshot['canTransfer']) {
            Auth::require('admissions.write');
            Auth::require('admissions.view');
            Auth::require('patients.view');
        }
        $source = null;
        $target = null;

        foreach ($snapshot['beds'] as $bed) {
            if ((int)($bed['admission_id'] ?? 0) === $admissionId
                && ($bed['admission_status'] ?? '') === 'active'
                && $bed['state'] === 'occupied') {
                $source = $bed;
            }
            if ($bedId > 0 && $bed['id'] === $bedId) {
                $target = $bed;
            }
        }

        if (!$source) {
            throw new ValidationException(['This admission is no longer active on the board.']);
        }
        if ($bedId > 0 && (!$target || $target['state'] !== 'available')) {
            throw new ValidationException(['That bed is not available. Choose another bed.']);
        }

        return ['source'=>$source, 'target'=>$target];
    }

    /**
     * The preview is not a reservation. The transaction in HospitalService
     * rechecks the source admission version and locks the destination.
     */
    public function transfer(array $input): void
    {
        Auth::require('beds.view');
        Auth::require('admissions.view');
        Auth::require('patients.view');
        Auth::require('admissions.write');

        foreach (['admission_id','bed_id','_source_bed','_expected_version'] as $key) {
            if (!is_string($input[$key] ?? null)
                || !ctype_digit($input[$key])
                || (int)$input[$key] < 1) {
                throw new ValidationException(['The transfer selection is incomplete. Reload the bed board.']);
            }
        }
        if (($input['confirm'] ?? '') !== '1') {
            throw new ValidationException(['Confirm the patient and destination before transferring.']);
        }

        (new HospitalService())->action(
            'admissions',
            (int)$input['admission_id'],
            'transfer',
            $input
        );
    }
}
