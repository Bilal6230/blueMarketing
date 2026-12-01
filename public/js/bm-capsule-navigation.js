/* Global ERP navigation: push-layout glass sidebar powered by authorized Blade menu. */
(function () {
  'use strict';
  function start() {
    const body = document.body;
    const bar = document.querySelector('.main-header.navbar');
    const source = document.querySelector('#bm-menu-source > .nav-sidebar');
    const tabs = document.getElementById('bm-capsule-tabs');
    const sidebar = document.getElementById('bm-capsule-flyout');
    const pane = document.getElementById('bm-capsule-items');
    const heading = document.getElementById('bm-capsule-title');
    const symbol = document.getElementById('bm-capsule-symbol');
    const stateLabel = document.getElementById('bm-capsule-pin');
    if (!source || !tabs || !sidebar || !pane) return;
    const stateKey = 'bm-active-menu-v3';
    const lastCategoryKey = 'bm-last-menu-v3';
    const dashboardPath = new URL(document.querySelector('a[aria-label="Go to Dashboard"]')?.href || '/admin/dashboard', location.origin).pathname;
    const isDashboard = location.pathname.replace(/\/$/, '') === dashboardPath.replace(/\/$/, '');
    if (isDashboard) sessionStorage.removeItem(stateKey);

    let menus = [];
    Array.from(source.children).forEach(function (entry) {
      if (!entry.classList.contains('nav-item')) return;
      const trigger = Array.from(entry.children).find(el => el.matches?.('a.nav-link'));
      const title = trigger?.querySelector('p')?.textContent.replace(/\s+/g,' ').trim();
      if (!title) return;
      const child = Array.from(entry.children).find(el => el.matches?.('ul.nav-treeview'));
      const icon = trigger.querySelector('i.nav-icon,i.fas,i.far');
      menus.push({
        title: title,
        icon: icon ? icon.className.replace(/\bright\b/g,'') : 'fas fa-circle',
        children: child, direct: trigger, grouped: null
      });
    });
    const employeeTitles = [
      'Store & Inventory', 'Labour Management', 'Employee Task Management',
      'Employee Attendance', 'Attendance Review'
    ];
    const employees = [];
    menus = menus.filter(function (menu) {
      if (menu.title === 'Dashboard' || menu.title === 'Sign Out') return false;
      if (employeeTitles.includes(menu.title)) {
        if (menu.title === 'Store & Inventory') menu.title = 'Inventory';
        employees.push(menu);
        return false;
      }
      if (menu.title === 'Definitions & Settings') menu.title = 'Definition';
      if (menu.title === 'Sales & Plot Management') menu.title = 'Plot Management';
      return true;
    });
    if (employees.length) {
      menus.push({title:'Employee Management',icon:'fas fa-users-cog',children:null,direct:null,grouped:employees});
    }
    // Ordering is explicit, but a category absent due to role restrictions stays absent.
    const order = ['Daily Entries','Reports','CRM','Plot Management','Employee Management','Definition','Administration'];
    menus.sort((a,b) => order.indexOf(a.title) - order.indexOf(b.title));
    if (!menus.length) return;

    function sizeSidebar() {
      // Main header is fixed; use its actual viewport bottom, not a hardcoded
      // 124px that includes the browser chrome shown in screenshots.
      const bottom = bar ? bar.getBoundingClientRect().bottom : 50;
      sidebar.style.setProperty('--bm-navbar-height', Math.max(0, Math.round(bottom)) + 'px');
      document.getElementById('bm-sidebar-edge')?.style.setProperty('--bm-sidebar-edge-top', Math.max(0, Math.round(bottom)) + 'px');
    }
    sizeSidebar();
    window.addEventListener('resize', sizeSidebar);
    const buttons = [];
    let pinned = -1;
    let active = -1;
     let navigating = false;
    const validHref = href => href && href !== '#' && !/^javascript:/i.test(href);
    function cloneLinks(menu) {
      const list = document.createElement('ul');
      list.className = 'nav nav-pills flex-column';
      const entries = menu.grouped || [menu];
      entries.forEach(function (entry) {
        if (entry.children && entry.children.children.length) {
          Array.from(entry.children.children).forEach(function (li) {
            const clone = li.cloneNode(true);
            clone.classList.remove('menu-open');
            clone.querySelectorAll('[data-widget]').forEach(el => el.removeAttribute('data-widget'));
            list.appendChild(clone);
          });
        } else if (entry.direct) {
          const li = document.createElement('li');
          li.className = 'nav-item';
          const a = entry.direct.cloneNode(true);
          a.removeAttribute('data-widget');
          if (entry.title === 'Inventory') {
            const p = a.querySelector('p');
            if (p) p.textContent = 'Inventory';
          }
          li.appendChild(a);
          list.appendChild(li);
        }
      });
      return list;
    }

    function markCurrentMenuPage(list) {
      const current = new URL(location.href);
      const normalize = path => path.replace(/\/$/, '') || '/';
      const links = Array.from(list.querySelectorAll('a[href]')).filter(link =>
        validHref(link.getAttribute('href')));
      const candidates = links.map(link => {
        try { return {link, url:new URL(link.href,location.origin)}; }
        catch (_) { return null; }
      }).filter(x => x && x.url.origin === current.origin &&
        normalize(x.url.pathname) === normalize(current.pathname));
      // Exact path + query first; then only a single query-free entry.
      const chosen = candidates.find(x => x.url.search === current.search) ||
        (candidates.filter(x => !x.url.search).length === 1
          ? candidates.find(x => !x.url.search) : null);
      list.querySelectorAll('a.nav-link.active').forEach(link => {
        link.classList.remove('active');
        link.removeAttribute('aria-current');
      });
      if (!chosen) return;
      chosen.link.classList.add('active');
      chosen.link.setAttribute('aria-current','page');
      // Keep any underlying nested menu visible for the active route.
      let parent = chosen.link.closest('ul.nav-treeview');
      while (parent && list.contains(parent)) {
        parent.hidden = false;
        parent.closest('li.nav-item')?.classList.add('menu-open');
        parent = parent.parentElement?.closest('ul.nav-treeview');
      }
    }
    // Definition master data is an accordion: one category open at a time.
    // Build it from the *already authorized* Blade links, never from a
    // hard-coded list that might expose pages to the wrong role.
    function definitionAccordion(list) {
      list.classList.add('bm-definition-accordion');
      const nodes = Array.from(list.children);
      const groups = [];
      let group = null;
      nodes.forEach(node => {
        if (node.classList.contains('bm-definition-heading')) {
          const container = document.createElement('li');
          container.className = 'bm-definition-group';
          const button = document.createElement('button');
          button.type = 'button';
          button.className = 'bm-definition-toggle';
          button.setAttribute('aria-expanded', 'false');
          button.textContent = node.textContent.trim();
          const chevron = document.createElement('i');
          chevron.className = 'fas fa-chevron-down';
          chevron.setAttribute('aria-hidden','true');
          button.appendChild(chevron);
          const items = document.createElement('ul');
          items.className = 'nav nav-treeview bm-definition-links';
          items.hidden = true;
          const id = 'bm-definition-panel-' + groups.length;
          items.id = id;
          button.setAttribute('aria-controls', id);
          container.append(button, items);
          list.appendChild(container);
          node.remove();
          group = {container, button, items};
          groups.push(group);
        } else if (group) {
          group.items.appendChild(node);
        }
      });
      if (!groups.length) return;

      // Distinguish deep links using query parameters first (e.g. bank
      // accounts vs settings, site list vs labour), then path alone.
      const current = new URL(location.href);
      const matches = (link, strict) => {
        if (!validHref(link.getAttribute('href'))) return false;
        try {
          const url = new URL(link.href, location.origin);
          const samePath = url.origin === current.origin &&
            url.pathname.replace(/\/$/,'') === current.pathname.replace(/\/$/,'');
          if (!samePath) return false;
          return strict ? url.search === current.search :
            (!url.search && !current.search);
        } catch (_) { return false; }
      };
      const links = groups.flatMap((g,i) =>
        Array.from(g.items.querySelectorAll('a[href]')).map(link => ({link, i})));
      let activeLink = links.find(x => matches(x.link, true));
      // Route query variations that aren't explicit Definition destinations
      // should not select a different link accidentally.
      if (!activeLink && !current.search) {
        activeLink = links.find(x => matches(x.link, false));
      }

      function select(index) {
        groups.forEach((g,i) => {
          const open = i === index;
          g.items.hidden = !open;
          g.container.classList.toggle('bm-definition-open', open);
          g.button.setAttribute('aria-expanded', String(open));
        });
      }
      groups.forEach((g,i) => g.button.addEventListener('click', () => {
        select(g.items.hidden ? i : -1);
      }));
      if (activeLink) {
        activeLink.link.classList.add('active');
        activeLink.link.setAttribute('aria-current', 'page');
        select(activeLink.i);
      } else {
        // Fresh Definition menu: show the first authorized category.
        select(0);
      }
    }
    function firstLink(index) {
      // Resolve only a server-rendered, permission-authorized leaf URL.
      const template = cloneLinks(menus[index]);
      return Array.from(template.querySelectorAll('a[href]'))
        .find(link => validHref(link.getAttribute('href')))?.href || null;
    }
    function apply() {
      const expanded = active >= 0 && !isDashboard;
      body.classList.toggle('bm-capsule-expanded', expanded);
      sidebar.classList.toggle('bm-is-open', expanded);
      sidebar.setAttribute('aria-hidden', String(!expanded));
      buttons.forEach((button,i) => {
        button.classList.toggle('bm-pinned', pinned === i);
        button.setAttribute('aria-expanded', String(expanded && active === i));
      });
      if (!expanded) return;
      const menu = menus[active];
      heading.textContent = menu.title;
      symbol.replaceChildren();
      const glyph = document.createElement('i');
      glyph.className = menu.icon;
      glyph.setAttribute('aria-hidden','true');
      symbol.appendChild(glyph);
      const links = cloneLinks(menu);
      if (menu.title === 'Definition') definitionAccordion(links);
      pane.replaceChildren(links);
      if (menu.title !== 'Definition') markCurrentMenuPage(links);
      stateLabel.textContent = pinned === active ? 'Pinned' : 'Preview';
    }
    function open(index) {
      if (index < 0 || isDashboard) return;
      if (active === index && sidebar.classList.contains('bm-is-open')) return;
      active = index;
      apply();
    }
    function collapse() {
      active = pinned = -1;
      sessionStorage.removeItem(stateKey);
      apply();
    }
    menus.forEach(function (menu,index) {
      const button = document.createElement('button');
      button.type = 'button';
      button.className = 'bm-capsule-tab';
      button.setAttribute('aria-controls','bm-capsule-flyout');
      button.setAttribute('aria-expanded','false');
      button.setAttribute('aria-label',menu.title+' menu');
      const glyph = document.createElement('i');
      glyph.className = menu.icon;
      glyph.setAttribute('aria-hidden','true');
      const label = document.createElement('span');
      label.textContent = menu.title;
      button.append(glyph,label);
      tabs.appendChild(button);
      buttons.push(button);
      button.addEventListener('click',function (event) {
        event.preventDefault();
        if (pinned === index) {
          // A second click collapses everything, even while pointer is here.
          collapse();
          return;
        }
        pinned = index;
        sessionStorage.setItem(stateKey,menu.title);
        sessionStorage.setItem(lastCategoryKey,menu.title);
        open(index);
        apply();
        const url = firstLink(index);
        if (url && location.href !== url && !navigating) {
          navigating = true;
          location.assign(url);
        }
      });
      button.addEventListener('keydown',function (event) {
        if (event.key === 'ArrowRight' || event.key === 'ArrowLeft') {
          event.preventDefault();
          buttons[(index+(event.key === 'ArrowRight'?1:menus.length-1))%menus.length].focus();
        }
        if (event.key === 'ArrowDown') {
          event.preventDefault();
          open(index);
          pane.querySelector('a[href]')?.focus();
        }
      });
    });
    pane.addEventListener('click',function (event) {
      const link = event.target.closest('a[href]');
      if (!link || !validHref(link.getAttribute('href'))) return;
      // Submenu links navigate normally and close sidebar on the destination.
      sessionStorage.removeItem(stateKey);
    });
    tabs.addEventListener('wheel',function (event) {
      if (tabs.scrollWidth > tabs.clientWidth+2 && Math.abs(event.deltaY)>Math.abs(event.deltaX)) {
        event.preventDefault();
        tabs.scrollLeft += event.deltaY;
      }
    },{passive:false});
    // A full-height 9px activation rail opens the current authorized menu
    // persistently until page click, tab toggle, or sidebar handle click.
    const edge = document.getElementById('bm-sidebar-edge');
    function categoryForCurrentPage() {
      function matches(menu, exactQuery) {
        return Array.from(cloneLinks(menu).querySelectorAll('a[href]')).some(link => {
          try {
            const url = new URL(link.href, location.origin);
            if (url.origin !== location.origin || url.pathname !== location.pathname) return false;
            return exactQuery ? url.search === location.search : (!url.search || url.search === location.search);
          } catch (_) { return false; }
        });
      }
      // Direct definition shortcuts may share a controller/path with their
      // operational module. Prefer an exact URL+query match over a broad path.
      let index = menus.findIndex(menu => matches(menu, true));
      if (index >= 0) return index;
      index = menus.findIndex(menu => matches(menu, false));
      if (index >= 0) return index;
      const last = sessionStorage.getItem(lastCategoryKey);
      const remembered = menus.findIndex(menu => menu.title === last);
      return remembered >= 0 ? remembered : 0;
    }
    if (edge) {
      if (isDashboard) edge.hidden = true;
      edge.addEventListener('pointerenter', function (event) {
        if (isDashboard || event.pointerType === 'touch' || active >= 0) return;
        const index = categoryForCurrentPage();
        // Edge reveal remains visible until an explicit click closes it.
        pinned = index;
        sessionStorage.setItem(stateKey, menus[index].title);
        open(index);
        apply();
      });
      edge.addEventListener('click', function (event) {
        event.stopPropagation();
        if (active >= 0) collapse();
      });
    }

    const sidebarToggle = document.getElementById('bm-sidebar-toggle');
    if (sidebarToggle) {
      sidebarToggle.addEventListener('click', function (event) {
        event.preventDefault();
        event.stopPropagation();
        collapse();
      });
    }
    // Clicking page content closes sidebar; buttons/forms retain their normal
    // behavior. Tabs and menu links use their own click handlers instead.
    document.addEventListener('pointerdown', function (event) {
      if (active < 0) return;
      if (sidebar.contains(event.target) || tabs.contains(event.target) ||
          edge?.contains(event.target) || bar?.contains(event.target)) return;
      collapse();
    });
    document.addEventListener('keydown',function (event) {
      if (event.key === 'Escape' && active >= 0) collapse();
    });
    // Explicitly close the sidebar on Dashboard/Home navigation.
    document.querySelectorAll('a[href]').forEach(function (link) {
      try {
        if (new URL(link.href,location.href).pathname === dashboardPath) {
          link.addEventListener('click',function(){sessionStorage.removeItem(stateKey);});
        }
      } catch (e) {}
    });
    if (!isDashboard) {
      const previous = sessionStorage.getItem(stateKey);
      pinned = menus.findIndex(menu => menu.title === previous);
      if (pinned >= 0) {
        active = pinned;
        apply();
      } else {
        sessionStorage.removeItem(stateKey);
      }
    } else {
      // Dashboard always stays full-width.
      body.classList.remove('bm-capsule-expanded');
    }
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start);
  else start();
})();
