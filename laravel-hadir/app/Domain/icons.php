<?php
function icon(string $name): string {
    $paths = [
        'dashboard'=>'<rect x="3" y="3" width="7" height="7" rx="2"/><rect x="14" y="3" width="7" height="7" rx="2"/><rect x="3" y="14" width="7" height="7" rx="2"/><rect x="14" y="14" width="7" height="7" rx="2"/>',
        'riwayat'=>'<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
        'absensi'=>'<rect x="5" y="4" width="14" height="17" rx="2"/><path d="M9 4V2h6v2M8 13l3 3 5-6"/>',
        'rekap'=>'<path d="M4 3v17h17M8 16V9m5 7V5m5 11v-5"/>',
        'devices'=>'<rect x="6" y="2" width="12" height="20" rx="3"/><path d="M9 6h6M9 10h6M10 16h4M11 19h2"/>',
        'users'=>'<circle cx="9" cy="8" r="3"/><path d="M3 21v-3a6 6 0 0112 0v3m1-16a3 3 0 010 6m2 3a5 5 0 013 4v3"/>',
        'hari_libur'=>'<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M7 3v4m10-4v4M3 11h18m-14 4h3"/>',
        'profile'=>'<circle cx="12" cy="8" r="4"/><path d="M4 22v-2a8 8 0 0116 0v2"/>',
        'arrow'=>'<path d="M5 12h14m-5-5 5 5-5 5"/>',
        'menu'=>'<path d="M4 6h16M4 12h16M4 18h16"/>',
        'logout'=>'<path d="M9 4H4v16h5m4-8h8m-4-4 4 4-4 4"/>',
    ];
    return '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . ($paths[$name] ?? $paths['dashboard']) . '</svg>';
}
