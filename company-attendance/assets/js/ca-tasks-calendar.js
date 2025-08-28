(function(){
  var tip, OFFSET = {x:14, y:10};

  function ensureTip(){
    if (!tip) {
      tip = document.createElement('div');
      tip.className = 'ca-tip';
      document.body.appendChild(tip);
    }
  }
  function moveTip(e){
    if (!tip) return;
    var vw = window.innerWidth, vh = window.innerHeight;
    var x = e.clientX + OFFSET.x, y = e.clientY + OFFSET.y;
    var r = tip.getBoundingClientRect();
    if (x + r.width > vw - 8) x = vw - r.width - 8;
    if (y + r.height > vh - 8) y = e.clientY - r.height - 8;
    tip.style.left = x + 'px';
    tip.style.top  = y + 'px';
  }

  // Hiển thị khi rê vào bất kỳ phần tử khớp selector (kể cả sinh sau DOMContentLoaded)
  document.addEventListener('mouseover', function(ev){
    var el = ev.target.closest('.task-pill.has-tip');
    if (!el) return;
    var html = el.getAttribute('data-ca-tip');
    if (!html) return;
    ensureTip();
    tip.innerHTML = html;
    tip.classList.add('show');
    moveTip(ev);
  });

  document.addEventListener('mousemove', function(ev){
    if (!tip || !tip.classList.contains('show')) return;
    var el = ev.target.closest('.task-pill.has-tip');
    if (!el) return;
    moveTip(ev);
  });

  document.addEventListener('mouseout', function(ev){
    var el = ev.target.closest('.task-pill.has-tip');
    if (!el || !tip) return;
    // rời hẳn anchor thì ẩn
    if (!el.contains(ev.relatedTarget)) {
      tip.classList.remove('show');
    }
  });
})();
