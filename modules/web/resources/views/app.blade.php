<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head id="head">
    <meta charset="utf-8">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0">
    <link rel="icon" type="image/svg+xml" href="/img/seat_plus_logo.svg">
    {{-- Runs before the first paint, otherwise a dark page flashes white. The key matches useTheme.js. --}}
    <script>
        (() => {
            const theme = localStorage.getItem('seatplus-theme') ?? 'auto';
            const isDark = theme === 'dark' || (theme === 'auto' && matchMedia('(prefers-color-scheme: dark)').matches);

            document.documentElement.classList.toggle('dark', isDark);
        })();
    </script>
    @vite('resources/js/app.js')
</head>
<body class="hold-transition sidebar-mini">

@inertia

<div id="destination"></div>


</body>
</html>
