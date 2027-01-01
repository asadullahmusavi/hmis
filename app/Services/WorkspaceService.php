<?php
declare(strict_types=1);

namespace App\Services;

use App\Support\{Auth, Database};

final class WorkspaceService
{
    private array $modules;
    private array $config;
    private Database $db;

    public function __construct()
    {
        $this->modules = require ROOT.'/config/modules.php';
        $this->config = require ROOT.'/config/workspace.php';
        $this->db = Database::get();
    }

    public function role(): array
    {
        $role = Auth::user()['role'] ?? '';
        return $this->config['roles'][$role] ?? [
            'title'=>'Your workspace',
            'description'=>'Open your assigned modules.',
            'tasks'=>[],
        ];
    }

    public function directory(): array
    {
        $groups = [];
        foreach ($this->modules as $key=>$module) {
            if (!Auth::can($key.'.view')) continue;
            $groups[$module['group']][$key] = [
                'title'=>$module['title'],
                'description'=>$this->config['modules'][$key]['description'] ?? '',
                'icon'=>$module['icon'],
                'canCreate'=>Auth::can($key.'.write'),
            ];
        }
        return $groups;
    }

    public function overview(): array
    {
        $role = $this->role();
        $tasks = [];
        foreach ($role['tasks'] as $task) {
            $key = $task['module'];
            if (!isset($this->modules[$key]) || !Auth::can($key.'.view')) continue;

            $module = $this->modules[$key];
            $where = [PatientRecovery::moduleScope($key)];
            $params = [];
            $query = [];
            if (isset($task['status']) && in_array('status',$module['columns'],true)) {
                $where[] = 'status=?';
                $params[] = $task['status'];
                $query['status'] = $task['status'];
            }
            if ($key==='appointments' && !empty($task['today'])) {
                $where[] = 'starts_at>=? AND starts_at<?';
                $params[] = date('Y-m-d');
                $params[] = date('Y-m-d',strtotime('+1 day'));
                $query['today'] = '1';
            }

            // Tables come only from the existing server-side module registry.
            $sql = 'SELECT COUNT(*) FROM '.$module['table'];
            if ($where) $sql .= ' WHERE '.implode(' AND ',$where);
            $tasks[] = [
                'label'=>$task['label'],
                'module'=>$module['title'],
                'icon'=>$module['icon'],
                'count'=>(int)$this->db->value($sql,$params),
                'url'=>'/modules/'.$key.($query?'?'.http_build_query($query):''),
            ];
        }

        return [
            'title'=>$role['title'],
            'description'=>$role['description'],
            'tasks'=>$tasks,
            'canViewBeds'=>Auth::can('beds.view'),
        ];
    }
}
