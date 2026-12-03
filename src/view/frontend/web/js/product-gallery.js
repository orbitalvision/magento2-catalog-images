define(['./product-scene'], function (mountScene) {
    'use strict';

    return function init(config, product) {
        const stage = product.querySelector('.ov-stage');
        const controls = product.querySelector('.ov-gallery-controls');
        const status = product.querySelector('.ov-scene-status');
        const sceneUrl = product.dataset.sceneUrl;
        const notice = stage.querySelector('.ov-scene-notice');
        const label = notice.querySelector('span');
        let view = 'photo';
        let sceneState = 'loading';
        let sceneMessage = '';
        let showingScene = false;
        let request;

        function paint() {
            const state = request && sceneState !== 'unavailable' ? 'loading' : sceneState;
            // A material change keeps the live camera on screen. The iframe handles its own blend.
            if (view === 'photo' || state === 'unavailable') showingScene = false;
            else if (state === 'ready') showingScene = true;
            scene.show(showingScene);
            stage.querySelector('.ov-photo').hidden = showingScene;
            notice.hidden = view === 'photo' || showingScene;
            notice.classList.toggle('is-loading', state === 'loading');
            const text = notice.hidden ? '' : (state === 'loading' ? 'Loading 3D view…' : sceneMessage);
            if (label.textContent !== text) label.textContent = text;
            const hint = showingScene ? 'Drag to rotate.' : '';
            if (status.textContent !== hint) status.textContent = hint;
            for (const button of controls.querySelectorAll('button')) {
                button.setAttribute('aria-pressed', String(button.dataset.view === view));
            }
        }

        // Prepare the selected variation behind the photo as soon as the gallery starts.
        const scene = mountScene(stage, sceneUrl, product.querySelector('h1').textContent + ' in 3D',
            (state, message = '') => {
                sceneState = state;
                sceneMessage = message;
                paint();
            });
        scene.select(product.dataset.fabricSku, product.dataset.legSku);

        // Request the same cacheable URL as normal navigation. PHP owns the price, cart and srcset.
        async function loadVariation(url, signal) {
            const response = await fetch(url, {signal});
            if (!response.ok) throw new Error('Product page unavailable');
            const html = new DOMParser().parseFromString(await response.text(), 'text/html');
            const next = html.querySelector('.ov-product');
            if (!next || next.dataset.sceneUrl !== sceneUrl || next.dataset.productSku !== product.dataset.productSku) {
                throw new Error('Product changed');
            }
            // Decode in the live document so the browser uses the same srcset candidate as the gallery.
            const nextPhoto = document.importNode(next.querySelector('.ov-photo'), true);
            const image = nextPhoto.querySelector('img');
            try {
                await image.decode();
            } catch {
                // Leave the link and alt text usable if the requested image cannot be displayed.
            }
            return {next, nextPhoto, nextOptions: next.querySelector('.ov-options')};
        }

        async function selectVariant(url, push, optionGroup) {
            request?.abort();
            if (push && url === location.href) {
                request = undefined;
                paint();
                return;
            }
            const current = new AbortController();
            request = current;
            paint();
            try {
                const variation = await loadVariation(url, current.signal);
                if (current.signal.aborted) return;
                const {next, nextPhoto, nextOptions} = variation;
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
                request = undefined;
                scene.select(product.dataset.fabricSku, product.dataset.legSku);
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
            if (!button) return;
            view = button.dataset.view;
            paint();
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
