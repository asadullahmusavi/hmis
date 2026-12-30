'use strict';

(() => {
    const board = document.querySelector('[data-bed-board]');
    if (!board) return;

    // Dragging is a convenience, not a prerequisite. The same GET preview
    // is reachable with native links, selects, keyboard and touch.
    let source = null;
    const announcement = board.querySelector('[data-bed-announcement]');
    const announce = text => { if (announcement) announcement.textContent = text; };
    const reset = () => {
        board.querySelectorAll('.bed-dragging,.bed-drop-ready,.bed-drop-over').forEach(card => {
            card.classList.remove('bed-dragging','bed-drop-ready','bed-drop-over');
        });
        source = null;
    };

    board.addEventListener('dragstart', event => {
        const card = event.target.closest('[data-bed-drag]');
        if (!card || !event.dataTransfer) return;
        // Never put patient names or medical identifiers in the drag payload.
        source = card;
        event.dataTransfer.effectAllowed = 'move';
        event.dataTransfer.setData('text/plain', 'hmis-bed-transfer');
        card.classList.add('bed-dragging');
        announce('Choose an available destination bed. The transfer is not saved yet.');
        board.querySelectorAll('[data-bed-drop]').forEach(target => {
            target.classList.add('bed-drop-ready');
        });
    });

    board.addEventListener('dragover', event => {
        if (!source) return;
        const target = event.target.closest('[data-bed-drop]');
        if (!target) return;
        event.preventDefault();
        if (event.dataTransfer) event.dataTransfer.dropEffect = 'move';
        board.querySelectorAll('.bed-drop-over').forEach(item => { if (item !== target) item.classList.remove('bed-drop-over'); });
        target.classList.add('bed-drop-over');
    });

    board.addEventListener('dragleave', event => {
        const target = event.target.closest('[data-bed-drop]');
        if (target && !target.contains(event.relatedTarget)) {
            target.classList.remove('bed-drop-over');
        }
    });

    board.addEventListener('drop', event => {
        const target = event.target.closest('[data-bed-drop]');
        if (!source || !target) return;
        event.preventDefault();
        const params = new URLSearchParams({
            admission: source.dataset.admission,
            source: source.dataset.bedId,
            version: source.dataset.version,
            bed: target.dataset.bedId
        });
        reset();
        // No write, reservation or optimistic success on drop.
        window.location.assign('/bed-board?' + params.toString() + '#transfer-workspace');
    });

    document.addEventListener('dragend', () => { reset(); announce(''); });
    window.addEventListener('pageshow', reset);
})();
