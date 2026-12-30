{{--
    Shared layout of an info card (ticket #282). Used by the Privatescan and Herniapoli templates, which only set the
    house style. Standalone HTML (preview and pdf), never inside the admin Vue app. $content is already cleaned.
--}}
@php
    $labels = [
        'nl' => ['terms' => 'Algemene voorwaarden', 'contact' => 'Contact', 'version' => 'Versie', 'published' => 'gepubliceerd op', 'draft' => 'CONCEPT – niet gepubliceerd'],
        'de' => ['terms' => 'Allgemeine Geschäftsbedingungen', 'contact' => 'Kontakt', 'version' => 'Version', 'published' => 'veröffentlicht am', 'draft' => 'ENTWURF – nicht veröffentlicht'],
        'en' => ['terms' => 'General terms and conditions', 'contact' => 'Contact', 'version' => 'Version', 'published' => 'published on', 'draft' => 'DRAFT – not published'],
    ][$language] ?? [];
    $contactLabels = ['phone' => 'Tel.', 'email' => 'E-mail', 'website' => 'Web'];
@endphp
<!DOCTYPE html>
<html lang="{{ $language }}">
<head>
    <meta charset="UTF-8">
    <title>{{ $brand }} – {{ $card->name }}</title>
    <style>
        body { font-family: Arial, Helvetica, sans-serif; font-size: 11pt; color: #1f2937; margin: 0; }
        .page { max-width: 760px; margin: 0 auto; padding: 24px; }
        .header { border-bottom: 3px solid {{ $color }}; padding-bottom: 12px; margin-bottom: 20px; }
        .header img { height: 48px; }
        .draft { background: #fef3c7; border: 1px solid #f59e0b; color: #92400e; font-weight: bold; padding: 8px 12px; margin-bottom: 16px; text-align: center; }
        h1.title { color: {{ $color }}; font-size: 20pt; margin: 0 0 16px 0; }
        .content h1, .content h2, .content h3 { color: {{ $color }}; }
        .content table { border-collapse: collapse; }
        .content td, .content th { border: 1px solid #d1d5db; padding: 4px 6px; }
        .footer { border-top: 1px solid #d1d5db; margin-top: 28px; padding-top: 10px; font-size: 9pt; color: #4b5563; }
        .footer a { color: {{ $color }}; }
    </style>
</head>
<body>
<div class="page">
    <div class="header" data-brand="{{ $template->value }}">
        @include('adminc.components.inline-image', ['path' => $template->logoPath(), 'alt' => $brand.' logo'])
    </div>

    @if ($meta['is_draft'])
        <div class="draft">{{ $labels['draft'] }}</div>
    @endif

    <h1 class="title">{{ $card->name }}</h1>

    <div class="content">
        {!! $content !!}
    </div>

    <div class="footer">
        <p><strong>{{ $brand }}</strong></p>
        @foreach ($template->contactDetails() as $key => $value)
            <p>{{ $contactLabels[$key] ?? $labels['contact'] }}: {{ $value }}</p>
        @endforeach
        <p><a href="{{ \App\Support\GeneralTermsLink::url() }}">{{ $labels['terms'] }}</a></p>
        @if ($meta['version'])
            <p>{{ $labels['version'] }} {{ $meta['version'] }}, {{ $labels['published'] }} {{ $meta['published_at']?->timezone(config('app.timezone'))->format('d-m-Y') }}</p>
        @endif
    </div>
</div>
</body>
</html>
