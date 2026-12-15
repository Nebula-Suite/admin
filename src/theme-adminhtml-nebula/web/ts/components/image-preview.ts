/**
 * Lightweight lightbox for vendor Image element previews.
 *
 * Magento\Framework\Data\Form\Element\Image emits
 *   <a previewlinkid="…" href="<media-url>"><img class="small-image-preview" …></a>
 * and a vanilla onclick listener that calls imagePreview() — a function defined
 * in mage/adminhtml/browser that doesn't load under nebula. Click did nothing.
 *
 * Build a single reusable modal in the body, hook every <a previewlinkid> to
 * open it with the linked image, dismiss via X / backdrop / ESC. No Alpine
 * dependency — pure DOM so it boots before Alpine and works on any page that
 * happens to render a vendor Image element.
 */

import { t } from '../i18n';

const MODAL_ID = 'nebula-image-preview-modal';

function ensureModal(): HTMLElement {
    let modal = document.getElementById(MODAL_ID);
    if (modal) return modal;

    // Presentation is components/image-preview.css. It was 30-odd lines of
    // `style.cssText` here, plus two mouseenter/mouseleave listeners doing a
    // :hover — the same D29 blind spot as the toast and the save overlay.
    modal = document.createElement('div');
    modal.id = MODAL_ID;
    modal.className = 'nebula-lightbox';

    const panel = document.createElement('div');
    panel.className = 'nebula-lightbox__panel';

    const img = document.createElement('img');
    img.id = `${MODAL_ID}-img`;
    img.alt = '';
    img.className = 'nebula-lightbox__img';

    const close = document.createElement('button');
    close.type = 'button';
    close.setAttribute('aria-label', t('Close preview'));
    close.innerHTML = '&times;';
    close.className = 'nebula-lightbox__close';
    close.addEventListener('click', () => hideModal());

    panel.appendChild(close);
    panel.appendChild(img);
    modal.appendChild(panel);

    modal.addEventListener('click', (e) => {
        if (e.target === modal) hideModal();
    });

    document.body.appendChild(modal);
    return modal;
}

function hideModal(): void {
    const modal = document.getElementById(MODAL_ID);
    if (modal) modal.classList.remove('is-open');
}

function showModal(src: string): void {
    const modal = ensureModal();
    const img = document.getElementById(`${MODAL_ID}-img`) as HTMLImageElement | null;
    if (img) img.src = src;
    modal.classList.add('is-open');
}

document.addEventListener('keydown', (e) => {
    if (e.key === 'Escape') hideModal();
});

function wireLink(link: HTMLAnchorElement): void {
    if (link.dataset.nebulaImagePreviewBound === '1') return;
    link.dataset.nebulaImagePreviewBound = '1';
    // Clear vendor's onclick — set inline by SecureHtmlRenderer to call the
    // mage/adminhtml/browser global imagePreview() that doesn't load under
    // nebula. Throwing ReferenceError every click is noisy and pointless.
    link.onclick = null;
    link.addEventListener('click', (e) => {
        e.preventDefault();
        const img = link.querySelector('img');
        const src = link.getAttribute('href') ?? img?.getAttribute('src') ?? '';
        if (src) showModal(src);
    });
}

export function bootImagePreview(): void {
    // Belt-and-braces stub for any vendor onclick we don't catch in time
    // (e.g. dynamically-rendered fields). Returning false matches what
    // vendor's stringified handler did after calling imagePreview.
    if (typeof (window as unknown as { imagePreview?: unknown }).imagePreview !== 'function') {
        (window as unknown as { imagePreview: () => boolean }).imagePreview = () => false;
    }
    const links = document.querySelectorAll<HTMLAnchorElement>('a[previewlinkid]');
    links.forEach(wireLink);
}
