/** Keep each dropdown's destination independent and wait for an explicit click. */
(() => {
    document.querySelectorAll('[data-dropdown-links]').forEach((module) => {
        const select = module.querySelector('select');
        const button = module.querySelector('.dropdown-links__button');
        const newTabNotice = module.querySelector('.dropdown-links__new-tab');

        const update = () => {
            const option = select.options[select.selectedIndex];
            const url = select.value && option ? option.dataset.url : '';
            button.hidden = !url;
            newTabNotice.hidden = true;
            if (!url) {
                button.removeAttribute('href');
                button.removeAttribute('target');
                button.removeAttribute('rel');
                return;
            }

            const opensNewTab = option.dataset.target === '_blank';
            button.href = url;
            button.textContent = option.dataset.buttonText || module.dataset.buttonText;
            button.target = opensNewTab ? '_blank' : '_self';
            button.rel = opensNewTab ? 'noopener noreferrer' : '';
            button.setAttribute('aria-label', `${button.textContent}: ${option.textContent}`);
            newTabNotice.hidden = !opensNewTab;
            if (opensNewTab) {
                button.setAttribute('aria-describedby', newTabNotice.id);
            } else {
                button.removeAttribute('aria-describedby');
            }
        };

        newTabNotice.id = `${select.id}-new-tab`;
        select.addEventListener('change', update);
        window.addEventListener('pageshow', update);
        update();
    });
})();
