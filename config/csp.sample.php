<?php
/**
 * CSP (Content Security Policy)
 * 
 * fell free to add your custom CSP.
 * 
 * original code by 2022 Hendro Wicaksono (hendrowicaksono@yahoo.com)
 * modified by Drajat Hasan (drajathasan20@gmail.com)
 */
if ((getenv('SLIMS_DESKTOP') ?: ($_SERVER['SLIMS_DESKTOP'] ?? '')) === '1') {
    return [
        "default-src 'self'",
        "base-uri 'self'",
        "script-src 'self' 'unsafe-inline' 'unsafe-eval'",
        "style-src 'self' 'unsafe-inline'",
        "img-src 'self' data: blob:",
        "connect-src 'self'",
        "frame-src 'self' blob:",
        "font-src 'self' data:",
        "media-src 'self' blob:",
        "object-src 'self'",
        "manifest-src 'self'",
        "worker-src 'self' blob:",
        "frame-ancestors 'self'"
    ];
}

return [
    "base-uri 'self'",
    "script-src 'self' 'unsafe-inline' 'unsafe-eval' *.google.com *.gstatic.com",
    "style-src 'self' 'unsafe-inline' *.bootstrapcdn.com *.googleapis.com",
    "img-src 'self' static.slims.web.id data:",
    "connect-src 'self' slims.web.id",
    "frame-src 'self' *.google.com",
    "font-src 'self' *.gstatic.com",
    "media-src 'self'",
    "object-src 'self'",
    "manifest-src 'self'", 
    "worker-src 'self'",
    "frame-ancestors 'self'"
];