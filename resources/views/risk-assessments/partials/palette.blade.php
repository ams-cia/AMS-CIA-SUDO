<?php

/*
 * Warna per kunci warna Risk Level (kolom risk_levels.color), efektivitas kontrol, dan status mitigasi.
 * Dimuat lewat App\Support\Risk\RiskPalette; berekstensi .blade.php supaya class Tailwind
 * di bawah ikut ter-scan saat build.
 */

return [
    'colors' => [
        'red' => ['cell' => 'bg-red-100 border-red-300 text-red-700', 'badge' => 'bg-red-50 text-red-700 border-red-200', 'dot' => 'bg-red-500', 'circle' => 'bg-red-50 border-red-300 text-red-700', 'card' => 'border-l-red-500', 'text' => 'text-red-600', 'legend' => 'bg-red-100 border-red-300'],
        'orange' => ['cell' => 'bg-orange-50 border-orange-200 text-orange-700', 'badge' => 'bg-orange-50 text-orange-700 border-orange-200', 'dot' => 'bg-orange-500', 'circle' => 'bg-orange-50 border-orange-300 text-orange-700', 'card' => 'border-l-orange-500', 'text' => 'text-orange-600', 'legend' => 'bg-orange-50 border-orange-200'],
        'amber' => ['cell' => 'bg-amber-100 border-amber-300 text-amber-700', 'badge' => 'bg-amber-100 text-amber-800 border-amber-200', 'dot' => 'bg-amber-500', 'circle' => 'bg-amber-100 border-amber-300 text-amber-700', 'card' => 'border-l-amber-500', 'text' => 'text-amber-600', 'legend' => 'bg-amber-100 border-amber-300'],
        'green' => ['cell' => 'bg-green-50 border-green-200 text-green-700', 'badge' => 'bg-green-50 text-green-700 border-green-200', 'dot' => 'bg-green-500', 'circle' => 'bg-green-50 border-green-300 text-green-700', 'card' => 'border-l-green-500', 'text' => 'text-green-600', 'legend' => 'bg-green-50 border-green-200'],
        'gray' => ['cell' => 'bg-gray-50 border-gray-200 text-gray-600', 'badge' => 'bg-gray-50 text-gray-700 border-gray-200', 'dot' => 'bg-gray-400', 'circle' => 'bg-gray-50 border-gray-300 text-gray-700', 'card' => 'border-l-gray-400', 'text' => 'text-gray-600', 'legend' => 'bg-gray-50 border-gray-200'],
    ],
    'effectiveness' => [
        'Effective' => 'text-green-600',
        'Partially Effective' => 'text-amber-600',
        'Ineffective' => 'text-red-600',
        'Not Assessed' => 'text-gray-500',
    ],
    'statuses' => [
        'Open' => 'bg-gray-50 text-gray-700 border-gray-200',
        'In Progress' => 'bg-blue-50 text-blue-700 border-blue-200',
        'Closed' => 'bg-green-50 text-green-700 border-green-200',
    ],
];
