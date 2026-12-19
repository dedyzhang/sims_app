@push('styles')
<style>
    .discipline-self-history :is(th, td) { white-space: normal; overflow-wrap: anywhere; }
    .discipline-self-history .discipline-cell-label { display: none; }

    @media (max-width: 767px) {
        .discipline-self-history, .discipline-self-history :is(thead, tbody) { display: block; }
        .discipline-self-history thead tr { display: flex; flex-wrap: wrap; padding: .25rem .75rem; }
        .discipline-self-history thead th, .dark .discipline-self-history thead th { background: transparent; padding: .5rem .375rem; border: 0; text-align: left; }
        .discipline-self-history thead th.max-md\:sr-only { padding: 0; }
        .discipline-self-history tbody tr { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: .625rem 1rem; padding: .875rem 1rem; border-top: 1px solid color-mix(in srgb, currentColor 12%, transparent); }
        .discipline-self-history tbody td { padding: 0; border: 0; text-align: start; }
        .discipline-self-history tbody td.text-center { text-align: center; }
        .discipline-self-history :is(.discipline-cell-detail, td[colspan]:not(.discipline-cell-initial)) { grid-column: 1 / -1; }
        .discipline-self-history .discipline-cell-label { display: block; font-size: .75rem; }
    }
</style>
@endpush
