/* BlueMarketing global capsule navigation. Source: permission-filtered Blade sidebar. */
(function () {
  'use strict';
  function start() {
    var body = document.body;
    var bar = document.querySelector('.main-header.navbar');
    var source = document.querySelector('#bm-menu-source > .nav-sidebar');
    var tabs = document.getElementById('bm-capsule-tabs');
    var flyout = document.getElementById('bm-capsule-flyout');
    var pane = document.getElementById('bm-capsule-items');
    var heading = document.getElementById('bm-capsule-title');
    var symbol = document.getElementById('bm-capsule-symbol');
    var pinLabel = document.getElementById('bm-capsule-pin');
    if (!bar || !source || !tabs || !flyout || !pane) return;

    var menus = [];
    Array.from(source.children).forEach(function (entry) {
      if (!entry.classList.contains('nav-item')) return;
      var trigger = Array.from(entry.children).find(function (el) {
        return el.matches && el.matches('a.nav-link');
      });
      if (!trigger) return;
      var text = trigger.querySelector('p');
      if (!text) return;
      var title = text.textContent.replace(/\s+/g, ' ').trim();
      if (!title) return;
      var child = Array.from(entry.children).find(function (el) {
        return el.matches && el.matches('ul.nav-treeview');
      });
      var icon = trigger.querySelector('i.nav-icon,i.fas,i.far');
      menus.push({
        title:title, icon:icon ? icon.className.replace(/\bright\b/g, '') : 'fas fa-circle',
        children:child, href:trigger.getAttribute('href') || '',
        direct:trigger
      });
    });
    if (!menus.length) return;

    // Dashboard already has the permanent home icon in the navbar.
    // Group staff-related links in one permission-preserving category.
    var employeeLabels = [
      'Store & Inventory', 'Labour Management', 'Employee Task Management',
      'Employee Attendance', 'Attendance Review'
    ];
    var employeeItems = [];
    menus = menus.filter(function (menu) {
      if (menu.title === 'Dashboard' || menu.title === 'Sign Out') return false;
      if (employeeLabels.indexOf(menu.title) >= 0) {
        if (menu.title === 'Store & Inventory') menu.title = 'Inventory';
        employeeItems.push(menu);
        return false;
      }
      return true;
    });
    menus.forEach(function (menu) {
      if (menu.title === 'Definitions & Settings') menu.title = 'Definition';
      if (menu.title === 'Sales & Plot Management') menu.title = 'Plot Management';
    });
    if (employeeItems.length) {
      // Use only source links that the authorized user was already allowed to see.
      var employeeMenu = {
        title: 'Employee Management', icon: 'fas fa-users-cog',
        children: null, href: '#', direct: null, grouped: employeeItems
      };
      var plotIndex = menus.findIndex(function (menu) {return menu.title === 'Plot Management';});
      menus.splice(plotIndex >= 0 ? plotIndex + 1 : menus.length, 0, employeeMenu);
    }
    if (!menus.length) return;

    var buttons = [], active = -1, pinned = -1, pointerTab = -1,
      overPanel = false, closeTimer = null, hoverTimer = null;
    var small = window.matchMedia('(hover: none)');
    function clearTimers() {
      if (closeTimer !== null) clearTimeout(closeTimer);
      if (hoverTimer !== null) clearTimeout(hoverTimer);
      closeTimer = hoverTimer = null;
    }
    function position() {
      flyout.style.setProperty('--bm-nav-bottom', Math.round(bar.getBoundingClientRect().bottom + 10) + 'px');
      if (active >= 0 && buttons[active]) {
        var r = buttons[active].getBoundingClientRect();
        var width = Math.min(348, window.innerWidth - 28);
        flyout.style.left = Math.round(Math.max(9, Math.min(window.innerWidth - width - 9, r.left))) + 'px';
      }
    }
    function buildContent(index) {
      var item = menus[index];
      heading.textContent = item.title;
      symbol.className = 'bm-capsule-symbol';
      symbol.replaceChildren();
      var glyph = document.createElement('i');
      glyph.className = item.icon;
      glyph.setAttribute('aria-hidden', 'true');
      symbol.appendChild(glyph);
      pane.replaceChildren();
      var list = document.createElement('ul');
      list.className = 'nav nav-pills flex-column';
      if (item.grouped) {
        item.grouped.forEach(function (grouped) {
          var li = document.createElement('li');
          li.className = 'nav-item';
          var a = grouped.direct.cloneNode(true);
          a.removeAttribute('data-widget');
          if (grouped.title === 'Inventory') {
            var label = a.querySelector('p');
            if (label) label.textContent = 'Inventory';
          }
          li.appendChild(a);
          list.appendChild(li);
        });
      } else if (item.children && item.children.children.length) {
        Array.from(item.children.children).forEach(function (child) {
          var clone = child.cloneNode(true);
          // Clone only markup already authorized and rendered by the server.
          clone.classList.remove('menu-open');
          clone.querySelectorAll('[data-widget]').forEach(function (node) { node.removeAttribute('data-widget'); });
          list.appendChild(clone);
        });
      } else {
        var li = document.createElement('li');
        li.className = 'nav-item';
        var a = item.direct.cloneNode(true);
        a.removeAttribute('data-widget');
        li.appendChild(a);
        list.appendChild(li);
      }
      pane.appendChild(list);
    }
    function show(index) {
      if (index < 0 || index >= menus.length) return;
      if (active !== index) {
        active = index;
        buildContent(index);
      }
      pinLabel.textContent = pinned === index ? 'Pinned' : 'Hover preview';
      buttons.forEach(function (button, i) {
        var expanded = i === index;
        button.setAttribute('aria-expanded', String(expanded));
        button.classList.toggle('bm-pinned', pinned === i);
      });
      position();
      flyout.classList.add('bm-is-open');
      flyout.setAttribute('aria-hidden', 'false');
    }
    function hide() {
      active = -1;
      pinned = -1;
      pointerTab = -1;
      flyout.classList.remove('bm-is-open');
      flyout.setAttribute('aria-hidden', 'true');
      buttons.forEach(function (button) {
        button.setAttribute('aria-expanded', 'false');
        button.classList.remove('bm-pinned');
      });
    }
    function scheduleClose() {
      if (closeTimer !== null) clearTimeout(closeTimer);
      closeTimer = setTimeout(function () {
        closeTimer = null;
        if (pinned < 0 && pointerTab < 0 && !overPanel && !flyout.contains(document.activeElement)) hide();
      }, 230);
    }
    menus.forEach(function (menu, index) {
      var btn = document.createElement('button');
      btn.type = 'button';
      btn.className = 'bm-capsule-tab';
      btn.setAttribute('aria-controls', 'bm-capsule-flyout');
      btn.setAttribute('aria-expanded', 'false');
      btn.setAttribute('aria-haspopup', 'true');
      btn.setAttribute('aria-label', menu.title + ' menu');
      var icon = document.createElement('i');
      icon.className = menu.icon;
      icon.setAttribute('aria-hidden', 'true');
      var label = document.createElement('span');
      label.textContent = menu.title;
      btn.appendChild(icon);
      btn.appendChild(label);
      tabs.appendChild(btn);
      buttons.push(btn);
      btn.addEventListener('pointerenter', function (ev) {
        if (ev.pointerType === 'touch') return;
        pointerTab = index;
        if (closeTimer !== null) clearTimeout(closeTimer);
        if (hoverTimer !== null) clearTimeout(hoverTimer);
        hoverTimer = setTimeout(function () {
          hoverTimer = null;
          // Moving to another tab switches panel and removes previous pin.
          if (pinned >= 0 && pinned !== index) pinned = -1;
          show(index);
        }, 70);
      });
      btn.addEventListener('pointerleave', function () {
        if (pointerTab === index) pointerTab = -1;
        if (hoverTimer !== null) {clearTimeout(hoverTimer);hoverTimer = null;}
        scheduleClose();
      });
      btn.addEventListener('click', function (ev) {
        ev.preventDefault();
        if (closeTimer !== null) clearTimeout(closeTimer);
        // When the selected tab is clicked again, unpin, but keep preview
        // visible while the pointer or keyboard focus remains on the tab.
        if (pinned === index) {
          pinned = -1;
          show(index);
          if (pointerTab !== index && document.activeElement !== btn) scheduleClose();
        } else {
          pinned = index;
          show(index);
        }
      });
      btn.addEventListener('focus', function () {
        if (pinned >= 0 && pinned !== index) pinned = -1;
        show(index);
      });
      btn.addEventListener('keydown', function (ev) {
        if (ev.key === 'ArrowRight' || ev.key === 'ArrowLeft') {
          ev.preventDefault();
          buttons[(index + (ev.key === 'ArrowRight' ? 1 : menus.length - 1)) % menus.length].focus();
        }
        if (ev.key === 'ArrowDown') {
          ev.preventDefault();
          show(index);
          var first = pane.querySelector('a[href],button:not([disabled])');
          if (first) first.focus();
        }
      });
    });
    tabs.addEventListener('wheel', function (event) {
      // Keep overflowing module categories reachable with ordinary mouse wheels.
      if (tabs.scrollWidth > tabs.clientWidth + 2 && Math.abs(event.deltaY) > Math.abs(event.deltaX)) {
        event.preventDefault();
        tabs.scrollLeft += event.deltaY;
      }
    }, {passive:false});
    tabs.addEventListener('pointerleave', function () {
      pointerTab = -1;
      scheduleClose();
    });
    flyout.addEventListener('pointerenter', function () {
      overPanel = true;
      if (closeTimer !== null) clearTimeout(closeTimer);
    });
    flyout.addEventListener('pointerleave', function () {
      overPanel = false;
      scheduleClose();
    });
    pane.addEventListener('click', function (event) {
      var link = event.target.closest('a[href]');
      if (link && (link.getAttribute('href') !== '#' || link.hasAttribute('data-toggle'))) {
        clearTimers();
        hide(); // navigational links and dialog actions close the capsule
      }
    });
    document.addEventListener('pointerdown', function (event) {
      if (!flyout.contains(event.target) && !tabs.contains(event.target)) {
        clearTimers();
        hide();
      }
    });
    document.addEventListener('keydown', function (event) {
      if (event.key === 'Escape' && active >= 0) {
        clearTimers();
        hide();
        if (buttons[0]) buttons[0].focus({preventScroll:true});
      }
    });
    document.addEventListener('focusin', function (event) {
      if (!flyout.contains(event.target) && !tabs.contains(event.target) && pinned < 0) scheduleClose();
    });
    window.addEventListener('resize', position);
    window.addEventListener('scroll', position, {passive:true});
    // Hide the unused AdminLTE sidebar from the layout at first paint via
    // the body class; no existing server-side permission checks are altered.
    body.classList.add('bm-capsule-shell');
    position();
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start);
  else start();
})();
