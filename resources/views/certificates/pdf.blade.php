<!DOCTYPE html>
<html lang="ms">
<head>
<meta charset="utf-8">
<style>
    @page { margin: 0; }
    body { margin: 0; font-family: "DejaVu Sans", sans-serif; color: #1f2937; }
    .page { position: relative; width: 297mm; height: 210mm; page-break-after: always; overflow: hidden; }
    .page:last-child { page-break-after: auto; }
    .background { position: absolute; top: 0; left: 0; width: 297mm; height: 210mm; }
    /* Placeholder frame, drawn only when no background image has been uploaded. */
    .frame { position: absolute; top: 10mm; left: 10mm; width: 273mm; height: 186mm; border: 2.5mm solid #1e3a8a; }
    .frame-inner { position: absolute; top: 15mm; left: 15mm; width: 265mm; height: 178mm; border: 0.6mm solid #b45309; }
    .content { position: absolute; top: 30mm; left: 30mm; width: 237mm; text-align: center; }
    .session { font-size: 13pt; letter-spacing: 1pt; text-transform: uppercase; color: #1e3a8a; font-weight: bold; }
    .title { margin-top: 6mm; font-size: 30pt; font-weight: bold; color: #b45309; text-transform: uppercase; letter-spacing: 2pt; }
    .lead { margin-top: 8mm; font-size: 12pt; }
    .name { margin-top: 4mm; font-size: 22pt; font-weight: bold; text-transform: uppercase; }
    .meta { margin-top: 2mm; font-size: 11pt; color: #4b5563; }
    .body { margin-top: 6mm; font-size: 12pt; line-height: 1.6; }
    .strong { font-weight: bold; }
    .rank { font-size: 18pt; font-weight: bold; color: #1e3a8a; text-transform: uppercase; }
    .signature { position: absolute; left: 30mm; bottom: 24mm; width: 90mm; text-align: center; font-size: 10pt; }
    .signature img { max-height: 18mm; max-width: 70mm; }
    .signature .line { border-top: 0.4mm solid #1f2937; margin-top: 2mm; padding-top: 1.5mm; }
    .signature .placeholder { height: 18mm; }
    .verify { position: absolute; right: 57mm; bottom: 24mm; width: 100mm; text-align: right; font-size: 8.5pt; color: #4b5563; line-height: 1.5; }
    .qr { position: absolute; right: 30mm; bottom: 22mm; width: 24mm; height: 24mm; }
    .revoked { position: absolute; top: 85mm; left: 0; width: 297mm; text-align: center; font-size: 60pt; font-weight: bold; color: #dc2626; opacity: 0.35; }
</style>
</head>
<body>
@foreach ($pages as $page)
    <div class="page">
        @if ($background)
            <img class="background" src="{{ $background }}" alt="">
        @else
            <div class="frame"></div>
            <div class="frame-inner"></div>
        @endif

        <div class="content">
            <div class="session">{{ $page['session'] }}</div>
            <div class="title">{{ $page['title'] }}</div>
            <div class="lead">Dengan ini disahkan bahawa</div>
            <div class="name">{{ $page['name'] }}</div>
            <div class="meta">
                @if ($page['matrix_no']){{ $page['matrix_no'] }} &middot; @endif{{ $page['faculty'] }}
            </div>
            <div class="body">
                @if ($page['is_achievement'])
                    telah memenangi
                    <div class="rank">{{ $page['rank'] }}</div>
                @else
                    telah menyertai
                @endif
                <span class="strong">{{ $page['sport'] ? $page['sport'].' — ' : '' }}{{ $page['event'] }}</span>
                @if ($page['role'])
                    <br>sebagai <span class="strong">{{ $page['role'] }}</span>
                @endif
            </div>
        </div>

        <div class="signature">
            @if ($signature)
                <img src="{{ $signature }}" alt="">
            @else
                <div class="placeholder"></div>
            @endif
            <div class="line">
                <span class="strong">{{ $signatory_name ?: '(Nama penandatangan)' }}</span><br>
                {{ $signatory_title ?: '(Jawatan penandatangan)' }}
            </div>
        </div>

        <div class="verify">
            No. Siri: <span class="strong">{{ $page['serial_no'] }}</span><br>
            Tarikh: {{ $page['issued_on'] }}<br>
            Kod pengesahan: <span class="strong">{{ $page['code'] }}</span><br>
            {{ $page['verify_url'] }}
        </div>
        <img class="qr" src="{{ $page['qr'] }}" alt="">

        @if ($page['revoked'])
            <div class="revoked">DIBATALKAN</div>
        @endif
    </div>
@endforeach
</body>
</html>
