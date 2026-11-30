<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Print {{ str($format)->replace('-', ' ')->title() }} · Knuckleball</title>
    <link href="https://use.typekit.net/hfy1qol.css" rel="stylesheet">
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; font-family: mundial, Inter, Arial, sans-serif; color: #111; background: #e5e7eb; }
        .toolbar { position: sticky; top: 0; display: flex; gap: 12px; align-items: center; justify-content: space-between; padding: 12px 16px; background: #D93C3F; color: #fff; }
        .toolbar a, .toolbar button { color: #fff; font: inherit; }
        .toolbar button { background: #fff; color: #D93C3F; border: 0; border-radius: 999px; padding: 8px 18px; font-weight: 700; cursor: pointer; }
        .toolbar p { margin: 0; font-size: 13px; opacity: .9; }
        .sheet { background: #fff; margin: 16px auto; box-shadow: 0 2px 10px rgba(0,0,0,.15); position: relative; overflow: hidden; }

        /* #10 envelope: 9.5in x 4.125in. SASE (#9): 8.875in x 3.875in */
        .envelope { width: 9.5in; height: 4.125in; }
        .envelope.sase { width: 8.875in; height: 3.875in; }
        .return { position: absolute; top: .35in; left: .4in; font-size: 10pt; line-height: 1.3; }
        .recipient { position: absolute; top: 1.75in; left: 4in; font-size: 13pt; line-height: 1.4; }
        .envelope.sase .recipient { left: 3.5in; top: 1.6in; }
        .stamp { position: absolute; top: .3in; right: .35in; width: .85in; height: 1in; border: 1px dashed #bbb; font-size: 8pt; color: #999; display: flex; align-items: center; justify-content: center; text-align: center; }

        /* Avery 5160: 8.5x11, 3 x 10 labels of 2.625in x 1in */
        .labels { width: 8.5in; height: 11in; padding: .5in .1875in 0; display: grid; grid-template-columns: repeat(3, 2.625in); grid-auto-rows: 1in; column-gap: .125in; }
        .label { padding: .1in .15in; font-size: 9pt; line-height: 1.25; display: flex; flex-direction: column; justify-content: center; overflow: hidden; }

        @media print {
            body { background: #fff; }
            .toolbar { display: none; }
            .sheet { margin: 0; box-shadow: none; page-break-after: always; break-after: page; }
            .stamp { display: none; }
        }
        @page { margin: 0; }
        @if (in_array($format, ['envelopes', 'sase'], true))
            @page { size: {{ $format === 'sase' ? '8.875in 3.875in' : '9.5in 4.125in' }}; margin: 0; }
        @else
            @page { size: letter; margin: 0; }
        @endif
    </style>
</head>
<body>
    <div class="toolbar">
        <div>
            <a href="{{ route('print.index') }}">← Back</a>
            <p>
                @switch($format)
                    @case('envelopes') {{ $recipients->count() }} #10 {{ Str::plural('envelope', $recipients->count()) }}. Feed envelopes into your printer's envelope tray. @break
                    @case('sase') {{ $recipients->count() }} SASE {{ Str::plural('envelope', $recipients->count()) }} (#9) addressed to you. @break
                    @case('labels') {{ count($labels) }} address {{ Str::plural('label', count($labels)) }} on Avery 5160 / 8160 sheets. @break
                    @default A sheet of 30 return address labels (Avery 5160 / 8160).
                @endswitch
                Print at 100% / "Actual size".
            </p>
        </div>
        <button type="button" onclick="window.print()">Print</button>
    </div>

    @if (in_array($format, ['envelopes', 'sase'], true))
        @foreach ($recipients as $recipient)
            <section class="sheet envelope {{ $format === 'sase' ? 'sase' : '' }}" aria-label="Envelope {{ $loop->iteration }}">
                @if ($format === 'envelopes')
                    <div class="return">@foreach ($returnLines as $line)<div>{{ $line }}</div>@endforeach</div>
                @endif
                <div class="stamp">Stamp</div>
                <div class="recipient">
                    @foreach ($format === 'sase' ? $returnLines : $recipient['lines'] as $line)
                        <div>{{ $line }}</div>
                    @endforeach
                </div>
            </section>
        @endforeach
    @else
        @foreach (array_chunk($labels, 30) as $page)
            <section class="sheet labels" aria-label="Label sheet {{ $loop->iteration }}">
                @foreach ($page as $lines)
                    <div class="label">@foreach ($lines as $line)<div>{{ $line }}</div>@endforeach</div>
                @endforeach
            </section>
        @endforeach
    @endif
</body>
</html>
