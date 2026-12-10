{{-- Installable app: the name, icon and colours used when Cooltek is added to a Home Screen. --}}
<link rel="manifest" href="{{ asset($manifest ?? 'manifest.webmanifest') }}">
<link rel="apple-touch-icon" href="{{ asset('app-icons/apple-touch-icon.png') }}">
<meta name="apple-mobile-web-app-title" content="{{ $appTitle ?? 'Cooltek' }}">
<meta name="mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-capable" content="yes">
