(function () {
  const pageSize = 6;

  function initialiseCalendar(calendar, previous) {
    const tabs = Array.from(calendar.querySelectorAll('[data-calendar-tab]'));
    const panels = Array.from(calendar.querySelectorAll('[data-calendar-panel]'));
    const discipline = calendar.querySelector('[data-calendar-discipline]');
    const day = calendar.querySelector('[data-calendar-day]');

    // Keep filters and expanded pages when an open calendar changes.
    ['[data-calendar-discipline]', '[data-calendar-day]'].forEach((selector) => {
      const select = calendar.querySelector(selector);
      const old = previous?.querySelector(selector);
      if (old && select && Array.from(select.options).some((option) => option.value === old.value)) {
        select.value = old.value;
      }
    });

    function filterPanel(panel) {
      const cards = Array.from(panel.querySelectorAll('[data-calendar-card]'));
      const disciplineValue = String(discipline?.value || '');
      const dayValue = String(day?.value || '');
      const page = Number(panel.dataset.page || 1);
      const matches = cards.filter((card) => (
        (!disciplineValue || card.dataset.discipline === disciplineValue)
        && (!dayValue || card.dataset.day === dayValue)
      ));

      const visible = new Set(matches.slice(0, page * pageSize));
      cards.forEach((card) => {
        card.hidden = !visible.has(card);
      });

      const empty = panel.querySelector('[data-calendar-filter-empty]');
      const actions = panel.querySelector('[data-calendar-actions]');
      if (empty) {
        empty.hidden = matches.length > 0 || cards.length === 0;
      }
      if (actions) {
        actions.hidden = matches.length <= page * pageSize;
      }
    }

    function activateTab(name) {
      panels.forEach((panel) => {
        const active = panel.dataset.calendarPanel === name;
        panel.hidden = !active;
        if (active) {
          filterPanel(panel);
        }
      });
      tabs.forEach((tab) => {
        const active = tab.dataset.calendarTab === name;
        tab.classList.toggle('is-active', active);
        tab.setAttribute('aria-selected', active ? 'true' : 'false');
      });
    }

    tabs.forEach((tab) => tab.addEventListener('click', () => activateTab(tab.dataset.calendarTab)));
    [discipline, day].forEach((select) => select?.addEventListener('change', () => {
      panels.forEach((panel) => {
        panel.dataset.page = '1';
      });
      const activePanel = panels.find((panel) => !panel.hidden);
      if (activePanel) {
        filterPanel(activePanel);
      }
    }));
    panels.forEach((panel) => {
      const old = previous?.querySelector(`[data-calendar-panel="${panel.dataset.calendarPanel}"]`);
      panel.dataset.page = old?.dataset.page || '1';
      panel.querySelector('[data-calendar-more]')?.addEventListener('click', () => {
        panel.dataset.page = String(Number(panel.dataset.page || 1) + 1);
        filterPanel(panel);
      });
    });

    const active = previous?.querySelector('[data-calendar-panel]:not([hidden])')?.dataset.calendarPanel;
    activateTab(tabs.some((tab) => tab.dataset.calendarTab === active) ? active : calendar.dataset.defaultTab);
  }

  function initialiseStickyCta(cta) {
    const targetId = decodeURIComponent(String(cta.hash || '').replace(/^#/, ''));
    const target = targetId ? document.getElementById(targetId) : null;
    if (!target) {
      return;
    }

    if (!('IntersectionObserver' in window)) {
      cta.classList.remove('is-hidden');
      return;
    }

    const observer = new IntersectionObserver((entries) => {
      const visible = entries.some((entry) => entry.isIntersecting);
      cta.classList.toggle('is-hidden', visible);
      cta.setAttribute('aria-hidden', visible ? 'true' : 'false');
      cta.tabIndex = visible ? -1 : 0;
    }, {
      root: null,
      threshold: 0,
    });

    observer.observe(target);
  }

  function loadCalendar(root) {
    const content = root.querySelector('[data-calendar-content]');
    const loading = root.querySelector('[data-calendar-loading]');
    const error = root.querySelector('[data-calendar-error]');
    let version = '';
    let due = 0;
    let pending = false;
    let timer;

    function schedule(seconds) {
      due = Date.now() + seconds * 1000;
      timer = setTimeout(refreshIfDue, seconds * 1000);
    }

    function refreshIfDue() {
      if (!document.hidden && Date.now() >= due) {
        refresh();
      }
    }

    async function refresh() {
      if (pending) return;
      pending = true;
      clearTimeout(timer);
      error.hidden = true;
      loading.hidden = Boolean(version);
      const controller = new AbortController();
      const timeout = setTimeout(() => controller.abort(), 20000);
      try {
        const response = await fetch(root.dataset.endpoint, {
          method: 'POST',
          cache: 'no-store',
          signal: controller.signal,
          body: new URLSearchParams({
            action: 'rsl_guestlist_calendar',
            source: root.dataset.calendarSource,
            signature: root.dataset.signature,
            version,
          }),
        });
        if (!response.ok) throw new Error('Calendar request failed');
        const { success, data } = await response.json();
        if (!success || !data?.version || !Number.isFinite(data.refreshIn)) {
          throw new Error('Invalid calendar response');
        }
        if (data.version !== version) {
          const template = document.createElement('template');
          template.innerHTML = data.html || '';
          const calendar = template.content.querySelector('[data-guestlist-calendar]');
          if (!calendar) throw new Error('Missing calendar');
          initialiseCalendar(calendar, content);
          content.replaceChildren(calendar);
          version = data.version;
          updateStickyCtas();
        }
        schedule(data.refreshIn);
      } catch {
        // Never keep stale booking links on screen after a failed refresh.
        content.replaceChildren();
        version = '';
        updateStickyCtas();
        error.hidden = false;
        schedule(30);
      } finally {
        clearTimeout(timeout);
        pending = false;
        loading.hidden = true;
      }
    }

    error.querySelector('button').addEventListener('click', refresh);
    document.addEventListener('visibilitychange', refreshIfDue);
    window.addEventListener('pageshow', refreshIfDue);
    refresh();
  }

  function updateStickyCtas() {
    let shown = false;
    document.querySelectorAll('[data-calendar-jump]').forEach((cta) => {
      const available = Boolean(cta.parentElement.querySelector('[data-calendar-card]'));
      cta.hidden = shown || !available;
      if (!cta.hidden) shown = true;
    });
  }

  function boot() {
    document.querySelectorAll('[data-calendar-jump]').forEach(initialiseStickyCta);
    document.querySelectorAll('[data-calendar-source]').forEach(loadCalendar);
    // Cached pages from before the rollout can still contain inline cards.
    document.querySelectorAll('[data-guestlist-calendar]').forEach((calendar) => initialiseCalendar(calendar));
    document.querySelectorAll('[data-calendar-sticky-cta]').forEach(initialiseStickyCta);
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', boot);
  } else {
    boot();
  }
})();
