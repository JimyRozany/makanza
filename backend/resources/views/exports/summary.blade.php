{{-- 7.4 PDF summary report (mPDF). Renders any report array: lists of rows as tables, maps as key/value tables. --}}
@php
    $label = fn (string $k): string => ucfirst(str_replace('_', ' ', $k));
    $cell = fn ($v): string => is_bool($v) ? ($v ? 'yes' : 'no') : (is_array($v) || is_object($v) ? json_encode($v, JSON_UNESCAPED_UNICODE) : (string) ($v ?? '—'));
    $isList = fn ($v): bool => is_array($v) && array_is_list($v) && $v !== [] && is_array($v[0]);
@endphp
<html>
<head>
<style>
    body { font-family: sans-serif; font-size: 10pt; color: #183A37; }
    h1 { font-size: 16pt; margin: 0 0 4pt; }
    h2 { font-size: 12pt; margin: 14pt 0 4pt; border-bottom: 1px solid #B8A48C; }
    .muted { color: #5C6660; font-size: 9pt; }
    table { border-collapse: collapse; width: 100%; margin-top: 4pt; }
    th, td { border: 1px solid #EFE3D0; padding: 3pt 5pt; text-align: left; }
    th { background: #F6EFE3; }
</style>
</head>
<body>
    <h1>MAKANZA — {{ $label($data['report']) }} report</h1>
    <div class="muted">
        {{ $data['range']['from'] }} → {{ $data['range']['to'] }} ({{ $data['range']['interval'] }})
        @foreach ((array) $data['filters'] as $k => $v) · {{ $label($k) }}: {{ $v }} @endforeach
        · generated {{ $generatedAt }} UTC
    </div>
    @foreach ($data as $section => $value)
        @continue(in_array($section, ['report', 'range', 'filters'], true))
        <h2>{{ $label($section) }}</h2>
        @if ($isList($value))
            <table>
                <tr>@foreach (array_keys($value[0]) as $col)<th>{{ $label($col) }}</th>@endforeach</tr>
                @foreach ($value as $row)
                    <tr>@foreach ($row as $v)<td>{{ $cell($v) }}</td>@endforeach</tr>
                @endforeach
            </table>
        @elseif (is_array($value))
            <table>
                @foreach ($value as $k => $v)
                    <tr><th>{{ $label((string) $k) }}</th><td>{{ $cell($v) }}</td></tr>
                @endforeach
            </table>
        @else
            <p>{{ $cell($value) }}</p>
        @endif
    @endforeach
</body>
</html>
