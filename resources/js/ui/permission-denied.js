export function isPermissionDenied(status, data) {
    return status === 403 && !!data && data.error === 'permission_denied';
}

export function readPermissionDenied(response) {
    if (!response || response.status !== 403) return Promise.resolve(false);
    return response.clone().json().then(function (data) { return isPermissionDenied(403, data); }, function () { return false; });
}

export function closeOverlayAround(el) {
    var overlay = el ? el.closest('.overlay') : null;
    if (!overlay || overlay.hidden) return;
    var closer = overlay.querySelector('[data-close]');
    if (closer) closer.click(); else overlay.hidden = true;
}
