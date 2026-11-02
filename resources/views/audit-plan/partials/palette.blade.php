<?php

/*
 * Warna lencana Status dan Priority Annual Audit, dipakai baris tabel (Blade) dan side panel (JavaScript).
 * Berekstensi .blade.php supaya class Tailwind di bawah ikut ter-scan saat build.
 */

return [
    'status' => [
        'Completed' => ['badge' => 'bg-green-100 text-citilinkDarkGreen', 'dot' => 'bg-citilinkDarkGreen'],
        'In Progress' => ['badge' => 'bg-blue-100 text-blue-700', 'dot' => 'bg-blue-600'],
        'Approved' => ['badge' => 'bg-emerald-100 text-emerald-800', 'dot' => 'bg-emerald-600'],
        'Planned' => ['badge' => 'bg-gray-100 text-gray-600', 'dot' => 'bg-gray-400'],
        'Proposed' => ['badge' => 'bg-purple-100 text-purple-700', 'dot' => 'bg-purple-600'],
        'Draft' => ['badge' => 'bg-slate-100 text-slate-700', 'dot' => 'bg-slate-400'],
        'Cancelled' => ['badge' => 'bg-red-50 text-red-700', 'dot' => 'bg-red-500'],
    ],
    'priority' => [
        'CRITICAL' => ['badge' => 'bg-red-50 text-red-700', 'text' => 'text-red-600', 'dot' => 'bg-red-600'],
        'HIGH' => ['badge' => 'bg-orange-50 text-orange-700', 'text' => 'text-orange-600', 'dot' => 'bg-orange-500'],
        'MEDIUM' => ['badge' => 'bg-yellow-50 text-yellow-800', 'text' => 'text-yellow-700', 'dot' => 'bg-yellow-500'],
        'LOW' => ['badge' => 'bg-green-50 text-green-700', 'text' => 'text-green-700', 'dot' => 'bg-green-500'],
    ],
    'fallback' => ['badge' => 'bg-slate-100 text-slate-700', 'text' => 'text-slate-700', 'dot' => 'bg-slate-400'],
];
