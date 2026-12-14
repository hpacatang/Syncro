import './bootstrap';
import * as bootstrap from 'bootstrap';

window.bootstrap = bootstrap;

const pendingPrefetches = new WeakMap();
const prefetchedUrls = new Set();
const prefetchDelay = 65;

function getPrefetchUrl(link) {
    if (!link || link.target || link.hasAttribute('download')
        || link.dataset.noPrefetch !== undefined
        || link.getAttribute('aria-disabled') === 'true') {
        return null;
    }

    const url = new URL(link.href, window.location.href);
    if (url.origin !== window.location.origin || !['http:', 'https:'].includes(url.protocol)
        || url.pathname.startsWith('/api/')
        || url.pathname.startsWith('/submission-media/')
        || /^\/(?:dashboard\/submissions\/[^/]+\/(?:review|evaluate)|org\/submissions\/[^/]+\/review)\/?$/.test(url.pathname)
        || /\.(?:avif|bmp|css|gif|ico|jpe?g|js|mp[34]|pdf|png|svg|webp|woff2?)$/i.test(url.pathname)
        || ['submission', 'enhance', 'highlight'].some((key) => url.searchParams.has(key))
        || (url.pathname === window.location.pathname
            && url.search === window.location.search)) {
        return null;
    }

    return url.href;
}

function prefetchLink(link) {
    const href = getPrefetchUrl(link);
    if (!href || prefetchedUrls.has(href) || navigator.connection?.saveData) {
        return;
    }

    prefetchedUrls.add(href);
    const prefetch = document.createElement('link');
    prefetch.rel = 'prefetch';
    prefetch.href = href;
    document.head.appendChild(prefetch);
}

function schedulePrefetch(link) {
    if (!getPrefetchUrl(link) || pendingPrefetches.has(link)) {
        return;
    }

    pendingPrefetches.set(link, window.setTimeout(() => {
        pendingPrefetches.delete(link);
        prefetchLink(link);
    }, prefetchDelay));
}

function cancelPrefetch(link) {
    const timer = pendingPrefetches.get(link);
    if (timer !== undefined) {
        window.clearTimeout(timer);
        pendingPrefetches.delete(link);
    }
}

document.addEventListener('pointerover', (event) => {
    if (event.pointerType !== 'touch') {
        schedulePrefetch(event.target.closest('a[href]'));
    }
});

document.addEventListener('pointerout', (event) => {
    const link = event.target.closest('a[href]');
    if (link && !link.contains(event.relatedTarget)) {
        cancelPrefetch(link);
    }
});

document.addEventListener('focusin', (event) => {
    schedulePrefetch(event.target.closest('a[href]'));
});

document.addEventListener('focusout', (event) => {
    const link = event.target.closest('a[href]');
    if (link && !link.contains(event.relatedTarget)) {
        cancelPrefetch(link);
    }
});

document.addEventListener('pointerdown', (event) => {
    if (event.button === 0 && event.pointerType !== 'touch') {
        const link = event.target.closest('a[href]');
        cancelPrefetch(link);
        prefetchLink(link);
    }
});
