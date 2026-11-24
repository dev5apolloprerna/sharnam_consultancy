<meta charset="utf-8" />
<title>{{ env('APP_NAME') }} | @yield('title')</title>
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta content="Themesbrand" name="author" />
<link rel="shortcut icon" href="{{ asset('assets/images/logo.png') }}">
<script src="{{ asset('assets/js/layout.js') }}"></script>
<link href="{{ asset('assets/css/bootstrap.min.css') }}" rel="stylesheet" type="text/css" />
<link href="{{ asset('assets/css/icons.min.css') }}" rel="stylesheet" type="text/css" />
<link href="{{ asset('assets/css/app.min.css') }}" rel="stylesheet" type="text/css" />
<link href="{{ asset('assets/css/custom.min.css') }}" rel="stylesheet" type="text/css" />
@yield('styles')
