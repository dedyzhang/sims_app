{{-- Status presensi hari ini. Butuh: $prs (?PresensiGuru), $prsTelat. --}}
@if(! $prs)
<div class="rk-v" style="color:#94a3b8">Belum</div><div class="rk-s">Belum presensi hari ini</div>
@else
<div class="rk-v {{ ['hadir' => 'rk-emerald', 'izin' => 'rk-amber', 'sakit' => 'rk-blue', 'alpa' => 'rk-rose'][$prs->status] ?? 'rk-slate' }}">{{ \App\Models\PresensiGuru::STATUS[$prs->status] ?? ucfirst($prs->status) }}</div>
@if($prs->status === 'hadir' && $prs->jam_masuk)<div class="rk-s">@if($prsTelat)<strong class="rk-amber">Terlambat</strong>@else Masuk tepat waktu @endif</div>@endif
@endif
