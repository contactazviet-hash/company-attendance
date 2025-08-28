(function() {
  const cfg = window.CATasksBoard || {};
  if (!cfg.ajax || !cfg.nonce) return;

  const $$ = (sel, root=document) => Array.from(root.querySelectorAll(sel));

  let dragCard = null, fromLane = null;

  function initDraggable() {
    $$('.ca-card-task').forEach(card => {
      if (card.dataset.dndInit) return;
      card.dataset.dndInit = '1';
      card.setAttribute('draggable', 'true');
      card.addEventListener('dragstart', e => {
        dragCard = card;
        fromLane = card.closest('.ca-drop');
        card.classList.add('dragging');
        e.dataTransfer.effectAllowed = 'move';
      });
      card.addEventListener('dragend', () => {
        card.classList.remove('dragging');
      });
    });
  }

  function initLanes() {
    $$('.ca-drop').forEach(lane => {
      lane.addEventListener('dragover', e => { e.preventDefault(); lane.classList.add('dragover'); });
      lane.addEventListener('dragleave', () => lane.classList.remove('dragover'));
      lane.addEventListener('drop', e => {
        e.preventDefault();
        lane.classList.remove('dragover');
        if (!dragCard) return;

        const taskId = parseInt(dragCard.dataset.taskId, 10);
        const to     = lane.dataset.status;
        if (!taskId || !to) return;

        // move lạc quan
        lane.appendChild(dragCard);

        const fd = new FormData();
        fd.append('action', 'ca_move_task');
        fd.append('task_id', taskId);
        fd.append('to', to);
        fd.append('nonce', cfg.nonce);

        fetch(cfg.ajax, { method: 'POST', credentials: 'same-origin', body: fd })
          .then(r => r.json()).then(json => {
            if (!json || !json.success) {
              if (fromLane) fromLane.appendChild(dragCard);
              alert(cfg.i18n && cfg.i18n.error ? cfg.i18n.error : 'Không thể cập nhật.');
            } else {
              dragCard.dataset.current = to;
            }
          })
          .catch(() => {
            if (fromLane) fromLane.appendChild(dragCard);
            alert(cfg.i18n && cfg.i18n.error ? cfg.i18n.error : 'Không thể cập nhật.');
          });
      });
    });
  }

  document.addEventListener('DOMContentLoaded', () => {
    initDraggable();
    initLanes();
  });
})();
