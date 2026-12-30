@extends('auth.layouts.app')

@section('title', 'Login')

@section('styles')
    <style>
        body {
            background-color: #f3f6fb;
        }

        .auth-page-wrapper {
            position: relative;
            display: flex;
            min-height: 100vh;
            flex-direction: column;
            overflow: hidden;
            background: linear-gradient(145deg, #f8fbff 0%, #edf3fb 100%);
        }

        .auth-page-content {
            display: flex;
            flex: 1;
            align-items: center;
            padding: 2rem 0 5rem;
        }

        .auth-one-bg-position {
            height: 320px;
            background: linear-gradient(120deg, #173b70 0%, #3975bc 100%);
        }

        .auth-page-content .container {
            position: relative;
        }

        .auth-page-content .card {
            border: 0;
            border-radius: 1rem;
            box-shadow: 0 1rem 3rem rgba(32, 54, 87, 0.12);
        }

        .auth-page-content .form-control {
            min-height: 46px;
        }

        .auth-page-content .btn-primary {
            min-height: 46px;
            background-color: #f58220;
            border-color: #f58220;
        }

        .auth-page-content .btn-primary:hover {
            background-color: #df6e12;
            border-color: #df6e12;
        }

        @media (max-width: 575.98px) {
            .auth-page-content {
                padding: 1rem 0 5rem;
            }

            .auth-page-content .text-center.mt-sm-5 {
                margin-top: 1rem !important;
            }
        }
    </style>
@endsection

@section('content')
    <div class="auth-page-wrapper">
        <div class="auth-one-bg-position auth-one-bg" id="auth-particles"></div>
        <div class="auth-page-content">
            <div class="container">
                <div class="row">
                    <div class="col-lg-12">
                        <div class="text-center mt-sm-5 mb-4 text-white-50">
                            <div>
                                <img src="{{ asset('assets/images/logo.png') }}" alt="{{ env('APP_NAME') }}" height="70">
                            </div>
                        </div>
                    </div>
                </div>

                <div class="row justify-content-center">
                    <div class="col-md-8 col-lg-6 col-xl-5">
                        <div class="card mt-4">

                            <div class="card-body p-4">
                                <div class="text-center mt-2">
                                    <h5 class="text-primary">Welcome To {{ env('APP_NAME') }}!</h5>
                                </div>
                                @if (session('error'))
                                    <span class="text-danger">{{ session('error') }}</span>
                                @endif

                                <div class="p-2 mt-4">
                                    <form method="POST" action="{{ route('login') }}">
                                        @csrf
                                        <div class="mb-3">
                                            <label for="email" class="form-label">Email</label>

                                            <input id="email" type="email"
                                                class="form-control @error('email') is-invalid @enderror"
                                                name="email" value="{{ old('email') }}" required autocomplete="email"
                                                autofocus placeholder="Enter Email Address.">

                                            @error('email')
                                                <span class="invalid-feedback" role="alert">
                                                    <strong>{{ $message }}</strong>
                                                </span>
                                            @enderror
                                        </div>

                                        <div class="mb-3">
                                            <label class="form-label" for="password-input">Password</label>
                                            <div class="position-relative auth-pass-inputgroup mb-3">
                                                <input type="password"
                                                    class="form-control pe-5 password-input @error('password') is-invalid @enderror"
                                                    name="password" required autocomplete="current-password"
                                                    placeholder="Enter Password" id="password-input">
                                                <button
                                                    class="btn btn-link position-absolute end-0 top-0 text-decoration-none text-muted password-addon"
                                                    type="button" id="password-addon"
                                                    aria-label="Toggle password visibility">
                                                    <i class="ri-eye-fill align-middle"></i>
                                                </button>
                                            </div>
                                        </div>
                                        <div class="mt-4">
                                            <button class="btn btn-primary w-100" type="submit">Sign In</button>
                                        </div>
                                    </form>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <footer class="footer">
            <div class="container">
                <div class="row">
                    <div class="col-lg-12">
                        <div class="text-center">
                            <p class="mb-0 text-muted">&copy;
                                <script>
                                    document.write(new Date().getFullYear())
                                </script> {{ env('APP_NAME') }}
                            </p>
                        </div>
                    </div>
                </div>
            </div>
        </footer>
    </div>
@endsection

@section('scripts')

@endsection
