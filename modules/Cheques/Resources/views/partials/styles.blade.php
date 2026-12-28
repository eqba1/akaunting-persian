@once
@push('css')
<style>
    .chq-card { background: #fff; border: 1px solid #e5e7eb; border-radius: 12px; padding: 20px; margin-bottom: 20px; }
    .chq-card h3 { font-size: 15px; font-weight: 600; margin: 0 0 14px; color: #111827; }
    .chq-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(220px, 1fr)); gap: 14px 18px; }
    .chq-field label { display: block; font-size: 13px; color: #374151; margin-bottom: 4px; }
    .chq-field .req { color: #dc2626; }
    .chq-input { width: 100%; font-size: 14px; padding: 8px 10px; border: 1px solid #d1d5db; border-radius: 8px; background: #fff; color: #111827; }
    .chq-input:focus { outline: none; border-color: #55588b; }
    .chq-input[readonly] { background: #f3f4f6; }
    textarea.chq-input { min-height: 70px; }
    .chq-table-wrap { overflow-x: auto; }
    .chq-table { width: 100%; border-collapse: collapse; font-size: 13px; }
    .chq-table th { text-align: start; font-weight: 600; color: #4b5563; background: #f9fafb; padding: 8px 10px; border-bottom: 1px solid #e5e7eb; white-space: nowrap; }
    .chq-table td { padding: 8px 10px; border-bottom: 1px solid #f1f5f9; vertical-align: middle; }
    .chq-table tr.chq-group td { background: #eef2ff; font-weight: 600; }
    .chq-table tfoot td { font-weight: 700; background: #f9fafb; border-top: 2px solid #e5e7eb; }
    .chq-table td .chq-input { min-width: 110px; padding: 6px 8px; }
    .chq-num { text-align: end; white-space: nowrap; direction: ltr; }
    .chq-btn { display: inline-flex; align-items: center; gap: 6px; font-size: 14px; padding: 8px 14px; border-radius: 8px; border: 1px solid #d1d5db; background: #fff; color: #111827; cursor: pointer; text-decoration: none; }
    .chq-btn:hover { background: #f3f4f6; }
    .chq-btn-primary { background: #55588b; border-color: #55588b; color: #fff; }
    .chq-btn-primary:hover { background: #3f4270; }
    .chq-btn-danger { background: #fff; border-color: #fca5a5; color: #b91c1c; }
    .chq-btn-danger:hover { background: #fef2f2; }
    .chq-btn-sm { font-size: 12px; padding: 4px 10px; }
    .chq-actions { display: flex; flex-wrap: wrap; gap: 8px; align-items: center; }
    .chq-tabs { display: flex; flex-wrap: wrap; gap: 4px; border-bottom: 1px solid #e5e7eb; margin-bottom: 16px; }
    .chq-tabs a { padding: 8px 14px; font-size: 14px; color: #4b5563; border-bottom: 2px solid transparent; text-decoration: none; }
    .chq-tabs a.active { color: #55588b; border-bottom-color: #55588b; font-weight: 600; }
    .chq-badge { display: inline-block; font-size: 12px; padding: 2px 8px; border-radius: 999px; background: #e5e7eb; color: #111827; white-space: nowrap; }
    .chq-badge-in_hand, .chq-badge-outstanding, .chq-badge-unused { background: #dbeafe; color: #1e40af; }
    .chq-badge-deposited { background: #fef3c7; color: #92400e; }
    .chq-badge-cleared, .chq-badge-cashed { background: #dcfce7; color: #166534; }
    .chq-badge-bounced, .chq-badge-void { background: #fee2e2; color: #991b1b; }
    .chq-badge-spent, .chq-badge-used { background: #ede9fe; color: #5b21b6; }
    .chq-badge-refunded { background: #f3f4f6; color: #374151; }
    .chq-muted { color: #6b7280; font-size: 13px; }
    .chq-overdue { color: #b91c1c; font-weight: 600; }
    .chq-kv { display: grid; grid-template-columns: repeat(auto-fill, minmax(240px, 1fr)); gap: 10px 18px; font-size: 14px; }
    .chq-kv div span:first-child { display: block; color: #6b7280; font-size: 12px; }
    .chq-summary { display: grid; grid-template-columns: repeat(auto-fill, minmax(180px, 1fr)); gap: 12px; }
    .chq-summary div { background: #f9fafb; border-radius: 8px; padding: 10px 12px; font-size: 13px; }
    .chq-summary strong { display: block; font-size: 16px; margin-top: 4px; direction: ltr; text-align: end; }
    .chq-flow { display: grid; grid-template-columns: repeat(auto-fill, minmax(170px, 1fr)); gap: 12px; }
    .chq-step { display: block; text-align: center; padding: 16px 10px; border-radius: 10px; background: #eef2ff; border: 1px solid #c7d2fe; color: #1e1b4b; text-decoration: none; font-size: 14px; }
    .chq-step:hover { background: #e0e7ff; }
    .chq-step small { display: block; color: #4b5563; margin-top: 6px; font-size: 12px; }
    .chq-arrow { text-align: center; color: #16a34a; font-size: 20px; line-height: 1; margin: 4px 0; }
    .chq-hidden { display: none; }
    .chq-hint { margin: 4px 0 0; color: #6b7280; font-size: 12px; }
    .chq-field-error { margin: 4px 0 0; color: #b91c1c; font-size: 12px; font-weight: 600; }
    .chq-field-error[hidden] { display: none; }
    .chq-input.chq-input--invalid { border-color: #dc2626; background: #fef2f2; }
    .chq-errors { background: #fef2f2; border: 1px solid #fecaca; color: #991b1b; border-radius: 8px; padding: 10px 14px; margin-bottom: 16px; font-size: 13px; }
    @media print { .chq-noprint { display: none !important; } }
</style>
@endpush
@endonce

@include('cheques::partials.jdate')
