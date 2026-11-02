<x-app-layout>
    @php
        $fieldLabels = [
            'year' => 'Tahun', 'department_id' => 'Group Divisi (ID)', 'unit_name' => 'Unit/Departemen', 'risk_owner' => 'Risk Owner',
            'process' => 'Aktivitas/Proses', 'category' => 'Jenis Risiko', 'title' => 'Risiko', 'description' => 'Keterangan',
            'cause' => 'Penyebab', 'impact_description' => 'Dampak', 'control_description' => 'Existing Control',
            'control_effectiveness' => 'Efektivitas Control', 'likelihood' => 'Likelihood', 'impact' => 'Impact',
            'risk_score' => 'Risk Score', 'risk_level' => 'Risk Level', 'mitigation' => 'Mitigasi', 'action_plan' => 'Action Plan',
            'pic' => 'PIC', 'target_date' => 'Target', 'status' => 'Status', 'notes' => 'Catatan',
        ];
        $show = fn ($value) => is_array($value) ? json_encode($value, JSON_UNESCAPED_UNICODE) : (filled($value) ? (string) $value : '(kosong)');
    @endphp

    <x-feature-banner
        badge="RISK ASSESSMENT"
        icon="fa-solid fa-clock-rotate-left"
        title="Audit Trail"
        description="Catatan siapa yang menambah, mengubah, menghapus, mengimpor, dan mengekspor data Risk Assessment, beserta nilai sebelum dan sesudahnya."
    />

    @include('risk-assessments.partials.nav')

    <div class="space-y-4">
        <form method="GET" action="{{ route('risk-assessments.audit-trail') }}" class="bg-white rounded-xl border border-gray-200 shadow-sm p-4 flex flex-wrap items-end gap-3">
            <div>
                <label for="filter-action" class="block text-[11px] font-bold text-gray-500 mb-1">Aktivitas</label>
                <select id="filter-action" name="action" class="border-gray-200 rounded-lg text-sm py-2 pl-3 pr-8 focus:border-citilinkGreen focus:ring-citilinkGreen bg-white">
                    <option value="">Semua aktivitas</option>
                    @foreach ($actions as $value => $label)
                        <option value="{{ $value }}" @selected($action === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <button type="submit" class="px-4 py-2 bg-citilinkDarkGreen hover:bg-emerald-800 text-white text-sm font-bold rounded-lg transition">Terapkan</button>
            <span class="ml-auto text-xs text-gray-500">{{ $logs->total() }} catatan</span>
        </form>

        <div class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden">
            <div class="overflow-x-auto">
                <table class="w-full text-left text-[13px]">
                    <thead class="bg-gray-50 border-b border-gray-200 text-[11px] font-bold uppercase tracking-wider text-gray-600">
                        <tr>
                            <th class="py-3 px-4">Waktu</th>
                            <th class="py-3 px-4">User</th>
                            <th class="py-3 px-4">Aktivitas</th>
                            <th class="py-3 px-4">Rincian</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @forelse ($logs as $entry)
                            @php $changes = $entry->changes ?? []; @endphp
                            <tr class="align-top">
                                <td class="py-3 px-4 whitespace-nowrap text-gray-600">{{ $entry->timestamp->locale('id')->translatedFormat('d M Y H:i') }}</td>
                                <td class="py-3 px-4 min-w-[9rem]">
                                    <p class="font-semibold text-gray-900">{{ $entry->user?->name ?? '-' }}</p>
                                    <p class="text-[11px] text-gray-500">{{ $entry->ip_address }}</p>
                                </td>
                                <td class="py-3 px-4 whitespace-nowrap">
                                    <span class="inline-flex px-2 py-0.5 rounded-md border text-[11px] font-bold bg-gray-50 text-gray-700 border-gray-200">{{ $actions[$entry->action] ?? $entry->action }}</span>
                                </td>
                                <td class="py-3 px-4 text-xs text-gray-700 min-w-[20rem]">
                                    @if (isset($changes['risk_code']))
                                        <p class="font-mono font-bold text-citilinkDarkGreen">{{ $changes['risk_code'] }}</p>
                                    @endif

                                    @if ($entry->action === 'risk.updated')
                                        <ul class="mt-1 space-y-1">
                                            @foreach ($changes['after'] ?? [] as $field => $after)
                                                <li>
                                                    <span class="font-semibold">{{ $fieldLabels[$field] ?? $field }}:</span>
                                                    <span class="text-gray-500 line-through">{{ $show($changes['before'][$field] ?? null) }}</span>
                                                    <i class="fa-solid fa-arrow-right text-[9px] text-gray-400 mx-1"></i>
                                                    <span class="text-gray-900">{{ $show($after) }}</span>
                                                </li>
                                            @endforeach
                                        </ul>
                                    @elseif (in_array($entry->action, ['risk.created', 'risk.deleted'], true))
                                        @php $snapshot = $changes['after'] ?? $changes['before'] ?? []; @endphp
                                        <p class="mt-1">{{ $snapshot['title'] ?? '' }}</p>
                                        <p class="text-gray-500">
                                            Tahun {{ $snapshot['year'] ?? '-' }} · Likelihood {{ $snapshot['likelihood'] ?? '-' }} × Impact {{ $snapshot['impact'] ?? '-' }}
                                            = {{ $snapshot['risk_score'] ?? '-' }} ({{ $snapshot['risk_level'] ?? '-' }})
                                        </p>
                                    @elseif (str_starts_with($entry->action, 'risk.import'))
                                        <p class="font-semibold text-gray-900">{{ $changes['file_name'] ?? '-' }}</p>
                                        <p class="text-gray-500">
                                            {{ $changes['total_rows'] ?? 0 }} data · {{ $changes['valid_rows'] ?? 0 }} valid · {{ $changes['error_rows'] ?? 0 }} error
                                            @isset($changes['errors'])
                                                · {{ $changes['errors'] }} kesalahan
                                            @endisset
                                        </p>
                                    @elseif ($entry->action === 'risk.exported')
                                        <p>{{ $changes['total'] ?? 0 }} data diekspor.</p>
                                        @if (! empty($changes['filters']))
                                            <p class="text-gray-500">Filter: {{ $show($changes['filters']) }}</p>
                                        @endif
                                    @elseif ($entry->action === 'risk.levels_updated')
                                        @foreach (['before' => 'Sebelum', 'after' => 'Sesudah'] as $key => $label)
                                            <p>
                                                <span class="font-semibold">{{ $label }}:</span>
                                                {{ collect($changes[$key] ?? [])->map(fn ($range, $name) => "{$name} {$range['min']}–{$range['max']}")->implode(', ') }}
                                            </p>
                                        @endforeach
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="4" class="py-14 text-center text-gray-400 text-sm">
                                    <i class="fa-regular fa-folder-open text-2xl mb-2 block"></i> Belum ada catatan aktivitas.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            {{ $logs->links(null, ['label' => 'catatan']) }}
        </div>
    </div>
</x-app-layout>
