// Values returned by upload endpoints or stored in file fields are data, not HTML.
export function escapeHtml(value) {
    return String(value == null ? '' : value).replace(/[&<>"']/g, character => ({
        '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'
    }[character]));
}

export function safeUrl(value, fallback = '#') {
    const url = String(value == null ? '' : value).trim();
    const normalized = url.replace(/[\u0000-\u0020\u007f]+/g, '');
    if (/^[a-z][a-z0-9+.-]*:/i.test(normalized) && !/^https?:\/\//i.test(normalized)) {
        return fallback;
    }
    return url;
}

export function safeImageUrl(value) {
    const url = String(value == null ? '' : value).trim();
    if (/^data:image\/(?:png|jpe?g|gif|webp|bmp|avif);base64,[a-z0-9+/=\r\n]+$/i.test(url)) {
        return url;
    }
    return safeUrl(url, '');
}
