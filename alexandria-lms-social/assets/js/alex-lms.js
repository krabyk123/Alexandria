document.addEventListener('DOMContentLoaded', function () {
  document.querySelectorAll('.alex-dashboard-nav__toggle').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var list = btn.parentElement.querySelector('.alex-dashboard-nav__list');
      if (list) list.classList.toggle('is-open');
    });
  });
  document.querySelectorAll('.alex-lesson-tabs').forEach(function (tabs) {
    var buttons = tabs.querySelectorAll('.alex-lesson-tabs__tab');
    var panels = tabs.querySelectorAll('.alex-lesson-tabs__panel');
    buttons.forEach(function (btn) {
      btn.addEventListener('click', function () {
        var target = btn.getAttribute('data-target');
        buttons.forEach(function (b) { b.classList.remove('is-active'); });
        panels.forEach(function (p) { p.classList.remove('is-active'); });
        btn.classList.add('is-active');
        var panel = tabs.querySelector('.alex-lesson-tabs__panel[data-panel="' + target + '"]');
        if (panel) panel.classList.add('is-active');
      });
    });
  });
  document.querySelectorAll('.alex-flash').forEach(function (item) {
    setTimeout(function () {
      item.style.opacity = '0';
      item.style.transition = 'opacity .3s ease';
      setTimeout(function(){ item.remove(); }, 350);
    }, 4500);
  });
});
