<!DOCTYPE html>
<html lang="en"><head><meta charset="utf-8"><title>{{ $track }} research titles</title>
<style>
    body { font: 9pt 'DejaVu Sans', sans-serif; color: #302c28; }
    h1 { font-size: 14pt; }
    table { width: 100%; border-collapse: collapse; table-layout: fixed; }
    th, td { text-align: left; vertical-align: top; padding: 5pt; border: .5pt solid #cfc7bd; overflow-wrap: break-word; }
    th { background: #f3eee8; font-size: 8pt; }
    th:first-child { width: 4%; } th:nth-child(2) { width: 13%; } th:nth-child(3) { width: 37%; }
    .category { color: #6b6560; font-size: 8pt; } .reference { font-weight: bold; color: #995323; } .remark { white-space: pre-line; }
</style></head><body>
@include('admin.reports.partials.track-letterhead')
<h1>{{ $track }} · Research titles</h1>
@include('admin.reports.partials.track-titles-table', ['pdf' => true])
</body></html>
