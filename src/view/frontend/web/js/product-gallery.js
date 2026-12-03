define(['./product-scene'], function (mountScene) {
    'use strict';

    return function init(config, product) {
        const stage = product.querySelector('.ov-stage');
        const controls = product.querySelector('.ov-gallery-controls');
        const status = product.querySelector('.ov-scene-status');
        const sceneUrl = product.dataset.sceneUrl;
        let scene;
        let view = 'photo';
        let ready = false;
        let message = '';
        let request;

        function paint() {
            const visible = view === 'scene' && ready;
            scene?.show(visible);
            stage.querySelector('.ov-photo').hidden = visible;
            const hint = view === 'scene' ? (ready ? 'Drag to rotate.' : message) : '';
            if (status.textContent !== hint) status.textContent = hint;
            for (const button of controls.querySelectorAll('button')) {
                button.setAttribute('aria-pressed', String(button.dataset.view === view));
            }
        }

        function selectView(next) {
            view = next;
            if (view === 'scene' && !scene) {
                scene = mountScene(stage, sceneUrl, product.querySelector('h1').textContent + ' in 3D',
                    (text, synced) => {
                        message = text;
                        ready = synced;
                        paint();
                    });
                scene.select(product.dataset.fabricSku, product.dataset.legSku);
            }
            paint();
        }

        // Request the same cacheable URL as normal navigation. PHP owns the price, cart and srcset.
        async function selectVariant(url, push, optionGroup) {
            request?.abort();
            if (push && url === location.href) return;
            const current = new AbortController();
            request = current;
            try {
                const response = await fetch(url, {signal: current.signal});
                if (!response.ok) throw new Error('Product page unavailable');
                const html = new DOMParser().parseFromString(await response.text(), 'text/html');
                const next = html.querySelector('.ov-product');
                if (!next || next.dataset.sceneUrl !== sceneUrl || next.dataset.productSku !== product.dataset.productSku) {
                    throw new Error('Product changed');
                }
                if (current.signal.aborted) return;
                const nextPhoto = next.querySelector('.ov-photo');
                const nextOptions = next.querySelector('.ov-options');
                const options = product.querySelector('.ov-options');
                const formKey = options.querySelector('input[name="form_key"]')?.value;
                if (formKey) nextOptions.querySelector('input[name="form_key"]').value = formKey;
                options.replaceWith(nextOptions);
                stage.querySelector('.ov-photo').replaceWith(nextPhoto);
                for (const thumb of controls.querySelectorAll('img')) {
                    thumb.src = next.querySelector('.ov-gallery-thumb').src;
                }
                product.dataset.fabricSku = next.dataset.fabricSku;
                product.dataset.legSku = next.dataset.legSku;
                if (push) history.pushState(null, '', url);
                scene?.select(product.dataset.fabricSku, product.dataset.legSku);
                paint();
                if (optionGroup) {
                    const group = Array.from(nextOptions.querySelectorAll('fieldset')).find(
                        fieldset => fieldset.querySelector('legend').textContent === optionGroup
                    );
                    group?.querySelector('[aria-current="true"]')?.focus({preventScroll: true});
                }
            } catch (e) {
                if (current.signal.aborted) return;
                location.assign(url);
            }
        }

        controls.hidden = false;
        controls.addEventListener('click', event => {
            const button = event.target.closest('button[data-view]');
            if (button) selectView(button.dataset.view);
        });
        product.addEventListener('click', event => {
            const link = event.target.closest('a.ov-choice');
            if (!link || event.defaultPrevented || event.button !== 0 || event.ctrlKey || event.metaKey ||
                event.shiftKey || event.altKey || link.origin !== location.origin || link.pathname !== location.pathname) return;
            event.preventDefault();
            selectVariant(link.href, true, link.closest('fieldset').querySelector('legend').textContent);
        });
        window.addEventListener('popstate', () => selectVariant(location.href, false));
    };
});
