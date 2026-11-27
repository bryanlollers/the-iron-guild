<!doctype html>
<html lang="en">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title>{{ ($pageNotFound ?? false) ? '404 | The Iron Guild' : 'The Iron Guild' }}</title>
        <link rel="icon" type="image/png" href="{{ Vite::asset('resources/images/guild-crest.png') }}">
        @viteReactRefresh
        @vite('resources/js/main.tsx')
    </head>
    <body>
        <div id="root" @if ($pageNotFound ?? false) data-page-not-found @endif></div>
    </body>
</html>
