/**
 * The setup workflow drawer.
 *
 * A linked file, not an inline block: `script-src 'self'` covers it and no nonce or content hash
 * is involved. Same reasoning as the bulk generator's component, one package over.
 *
 * Registered on `alpine:init` AND immediately when Alpine is already present. Which of the two
 * happens depends on script order between packages, and only registering on the event loses the
 * race whenever this file loads late. The image package documents the same trap.
 */
(function () {
    'use strict';

    /** Set once the merchant has seen the panel open by itself, so it only ever happens once. */
    var SEEN_KEY = 'nebula.landingPage.workflowSeen';

    /** The toolbar button that opens this panel, by the event it emits. */
    var TRIGGER_SELECTOR = '[data-nebula-emits="nebula-landing-page-howto"]';

    /**
     * Read a flag without letting a locked-down browser take the page with it.
     *
     * localStorage throws on access, not just on write, when storage is blocked by policy or in
     * some private windows. An exception here would break this component's init and take Alpine's
     * whole tree with it, over a preference.
     *
     * @param {string} key
     * @returns {boolean}
     */
    function readFlag(key) {
        try {
            return window.localStorage.getItem(key) === '1';
        } catch (e) {
            return false;
        }
    }

    /**
     * @param {string} key
     * @returns {void}
     */
    function writeFlag(key) {
        try {
            window.localStorage.setItem(key, '1');
        } catch (e) {
            // A browser that will not remember the preference simply asks again.
        }
    }

    /**
     * @param {{isNew: boolean, done: number, total: number}} config
     * @returns {object} Alpine component
     */
    function component(config) {
        return {
            isNew: !!config.isNew,
            done: config.done || 0,
            total: config.total || 0,

            init: function () {
                this.decorateTrigger();

                // Opened once, unprompted, on a page that does not exist yet — the only moment the
                // six steps are news. Never again on any page, because a panel that reopens itself
                // is one merchants learn to close without reading.
                if (this.isNew && !readFlag(SEEN_KEY)) {
                    writeFlag(SEEN_KEY);
                    this.$nextTick(this.open.bind(this));
                }
            },

            /**
             * Put the progress count on the toolbar button.
             *
             * Written into the button rather than declared with it, because the button is the form
             * engine's and its label comes from a static definition: the engine has no idea what a
             * landing page essential is. Closing the drawer would otherwise hide the one number
             * that answers "is this page finished", which is the panel's most useful output for
             * anyone coming back to a draft.
             *
             * @returns {void}
             */
            decorateTrigger: function () {
                if (this.isNew || !this.total) {
                    return;
                }

                var trigger = document.querySelector(TRIGGER_SELECTOR);

                if (!trigger || trigger.querySelector('.nebula-lp-workflow__badge')) {
                    return;
                }

                var badge = document.createElement('span');
                badge.className = 'nebula-lp-workflow__badge';
                badge.textContent = this.done + '/' + this.total;
                trigger.appendChild(badge);
            },

            /** @returns {void} */
            open: function () {
                if (this.$refs.dialog && !this.$refs.dialog.open) {
                    this.$refs.dialog.showModal();
                }
            },

            /** @returns {void} */
            close: function () {
                if (this.$refs.dialog && this.$refs.dialog.open) {
                    this.$refs.dialog.close();
                }
            },

            /**
             * Send the merchant to the part of the form a step is about.
             *
             * TWO FORMS, ONE PANEL. The tabbed definition has a tab per step; the classic one is a
             * single scroll with a fieldset per step. Rather than ship two panels, this tries the
             * tab first and falls back to the fieldset, so the same drawer is correct in both and
             * neither definition has to tell it which it is.
             *
             * @param {string} tabId Layout node id of the tab, from `data-nebula-tab-id`.
             * @param {string} key Step key, which is also the classic form's fieldset key.
             * @returns {void}
             */
            goToStep: function (tabId, key) {
                // Closed first in both branches: the dialog is modal, so the background is inert
                // and focusing or scrolling anything behind it would silently do nothing.
                var tab = tabId ? document.querySelector('[data-nebula-tab-id="' + tabId + '"]') : null;

                if (tab) {
                    this.close();
                    // The tab's own button, so this cannot drift from what clicking the tab does.
                    tab.click();
                    tab.focus();

                    return;
                }

                this.goToFieldset(key);
            },

            /**
             * The classic form's equivalent: scroll the step's panel into view, opening it first.
             *
             * `data-nebula-fieldset` is the form engine's existing handle and the classic landing
             * page definition keys its fieldsets with the same words the workflow steps use, so
             * nothing had to be added on either side to make this addressable.
             *
             * @param {string} key
             * @returns {void}
             */
            goToFieldset: function (key) {
                if (!key) {
                    return;
                }

                var panel = document.querySelector('[data-nebula-fieldset="' + key + '"]');

                if (!panel) {
                    return;
                }

                var reveal = function () {
                    // Collapsed panels are <details>. Scrolling to a closed one lands the merchant
                    // on a title bar with the thing they asked for hidden under it.
                    if (panel.tagName === 'DETAILS' && !panel.open) {
                        panel.open = true;
                    }

                    // Focus first, then scroll. Focusing moves the page's attention off the trigger
                    // button, so nothing is left competing with the scroll.
                    var focusable = panel.querySelector('input, select, textarea, button');

                    if (focusable) {
                        focusable.focus({preventScroll: true});
                    }

                    // Instant, not smooth. A smooth scroll is suppressed outside a foregrounded
                    // tab — measured here as scrolling exactly 0 where the default scrolled 2094 —
                    // and this is a navigation jump the merchant just asked for, where arriving is
                    // the point and the 3000px glide is only a delay.
                    panel.scrollIntoView({block: 'start'});
                };

                this.close();

                // AFTER THE CLOSE, AND ON A TIMER, both parts measured rather than assumed.
                //
                // A modal <dialog> makes the page behind it inert and unscrollable, so scrolling in
                // the same turn as the close does nothing at all: the panel opened, took focus, and
                // stayed 2900px down the page.
                //
                // Two more obvious deferrals were tried and rejected. requestAnimationFrame does not
                // fire in a background tab, so the jump would silently do nothing there. The dialog's
                // own `close` event looked like the honest signal and never fired on this page —
                // `close()` is native and unpatched and `open` does flip to false, so the reason is
                // still unexplained, which is exactly why nothing should depend on it. A timer is the
                // one option with no such surprise.
                setTimeout(reveal, 0);
            }
        };
    }

    function register() {
        if (window.Alpine) {
            window.Alpine.data('nebulaLandingPageWorkflow', component);
        }
    }

    register();
    document.addEventListener('alpine:init', register);
})();
