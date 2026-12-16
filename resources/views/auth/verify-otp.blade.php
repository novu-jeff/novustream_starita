@extends('layouts.auth')

@section('content')
<div class="login otp-login-page">
    <div class="container otp-shell">
        <form method="POST" action="{{ $verifyRoute ?? route('register.verify.store') }}">
            @csrf
            <img class="otp-brand" src="{{ asset('images/client1nobg.png') }}" alt="Sta. Rita Water District">
            <h1 class="otp-title">{{ $pageTitle ?? 'Verify your email' }}</h1>
            <p class="otp-description">Enter the 6-digit code sent to <strong>{{ $maskedEmail }}</strong>.</p>

            @if(session('status'))
                <div class="alert alert-success otp-alert" role="status">{{ session('status') }}</div>
            @endif
            @if(session('error'))
                <div class="alert alert-danger otp-alert" role="alert">{{ session('error') }}</div>
            @endif
            @if(!empty($lockedUntil))
                <div class="alert alert-danger otp-alert" id="otpLockMessage" role="alert"
                    data-remaining-seconds="{{ $lockoutRemainingSeconds ?? 0 }}">
                    Verification is locked until {{ $lockedUntil }}.
                </div>
            @endif

            <div class="otp-entry">
                <input type="hidden" name="otp" id="otpValue" value="{{ old('otp') }}">
                <div class="otp-digit-group" role="group" aria-label="6-digit verification code">
                    @for($digitIndex = 0; $digitIndex < 6; $digitIndex++)
                        <input
                            type="text"
                            class="form-control otp-digit @error('otp') is-invalid @enderror"
                            inputmode="numeric"
                            autocomplete="{{ $digitIndex === 0 ? 'one-time-code' : 'off' }}"
                            maxlength="1"
                            pattern="[0-9]"
                            aria-label="Digit {{ $digitIndex + 1 }} of 6"
                            value="{{ substr((string) old('otp', ''), $digitIndex, 1) }}"
                            @if(!empty($lockedUntil) || !empty($codeExpired)) disabled @endif
                            @if($digitIndex === 0) autofocus @endif
                        />
                    @endfor
                </div>
                @if(empty($lockedUntil))
                    @error('otp')
                        <span class="otp-error" role="alert">{{ $message }}</span>
                    @enderror
                @endif
            </div>

            @if(isset($attemptsRemaining))
                <p class="otp-meta">{{ $attemptsRemaining }} of 5 attempts remaining</p>
            @endif
            <p class="otp-expiry">Code expires in <strong id="otpCountdown" data-expires-at="{{ $expiresAtTimestampMs ?? 0 }}">--:--</strong></p>
            <button class="otp-submit" type="submit" id="otpVerifyButton" @if(!empty($lockedUntil) || !empty($codeExpired)) disabled @endif>{{ $submitLabel ?? 'Verify and continue' }}</button>
        </form>
        <form method="POST" action="{{ $resendRoute ?? route('register.verify.resend') }}" class="otp-resend">
            @csrf
            <button type="submit" id="otpResendButton" @if(!empty($lockedUntil) || (int) ($resendCooldownSeconds ?? 0) > 0) disabled @endif>Resend code</button>
            <p class="otp-resend-hint" id="otpResendHint" aria-live="polite"></p>
        </form>
    </div>
</div>
@include('auth.partials.water-loader', [
    'loaderTitle' => ($pageTitle ?? '') === 'Verify your login' ? 'Signing you in' : 'Verifying your code',
    'loaderNote' => 'Please wait. On a slow connection this stays up until verification finishes.',
])
@include('auth.partials.water-loader-script')
<script>
    (() => {
        const form = document.querySelector('.otp-shell form:first-of-type');
        const hiddenOtp = document.getElementById('otpValue');
        const digitInputs = Array.from(document.querySelectorAll('.otp-digit'));
        if (!form || !hiddenOtp || digitInputs.length !== 6) return;

        const syncOtp = () => {
            hiddenOtp.value = digitInputs.map(input => input.value).join('');
        };
        const fillDigits = (value, startAt = 0) => {
            const digits = value.replace(/\D/g, '').slice(0, 6 - startAt);
            for (let index = 0; index < digits.length; index++) digitInputs[startAt + index].value = digits[index];
            syncOtp();
            const nextInput = digitInputs[Math.min(startAt + digits.length, 5)];
            nextInput.focus();
            nextInput.select();
        };

        digitInputs.forEach((input, index) => {
            input.addEventListener('input', () => {
                const value = input.value.replace(/\D/g, '');
                if (value.length > 1) {
                    input.value = '';
                    fillDigits(value, index);
                    return;
                }
                input.value = value.slice(-1);
                syncOtp();
                if (input.value && index < digitInputs.length - 1) digitInputs[index + 1].focus();
            });
            input.addEventListener('keydown', event => {
                if (event.key === 'Backspace' && !input.value && index > 0) digitInputs[index - 1].focus();
                else if (event.key === 'ArrowLeft' && index > 0) digitInputs[index - 1].focus();
                else if (event.key === 'ArrowRight' && index < digitInputs.length - 1) digitInputs[index + 1].focus();
            });
            input.addEventListener('paste', event => {
                event.preventDefault();
                fillDigits(event.clipboardData.getData('text'), index);
            });
        });
        form.addEventListener('submit', syncOtp);
        syncOtp();

        const loader = document.getElementById('water-login-loader');
        const fill = loader && window.WaterFill ? window.WaterFill(loader) : null;
        let verifying = false;

        window.addEventListener('pageshow', function () {
            verifying = false;
            if (fill) fill.hide();
            if (verifyButton && !lockMessage && countdown && countdown.textContent !== 'Expired') {
                verifyButton.disabled = false;
            }
        });

        form.addEventListener('submit', async function (event) {
            if (!fill) return;
            if (verifying) {
                event.preventDefault();
                return;
            }
            syncOtp();
            if (hiddenOtp.value.length !== 6) return;
            event.preventDefault();
            verifying = true;
            if (verifyButton) verifyButton.disabled = true;
            fill.start();

            try {
                const response = await fetch(form.action, {
                    method: 'POST',
                    body: new FormData(form),
                    credentials: 'same-origin',
                    redirect: 'follow',
                    headers: { 'Accept': 'text/html' }
                });

                const finalUrl = new URL(response.url, window.location.href);
                const verifyUrl = new URL(form.action, window.location.href);
                const stayedHere = finalUrl.origin === verifyUrl.origin && finalUrl.pathname === verifyUrl.pathname;

                if (!response.ok || stayedHere) {
                    if (response.ok) applyOtpPage(await response.text());
                    else showOtpAlert(response.status === 419
                        ? 'Your verification session expired. Sign in again.'
                        : 'Verification could not be completed. Please try again.');
                    await fill.untilReady();
                    verifying = false;
                    fill.hide();
                    return;
                }

                await fill.complete();
                window.location.assign(response.url);
            } catch (error) {
                showOtpAlert('The connection was interrupted. Check your internet and try again.');
                await fill.untilReady();
                verifying = false;
                fill.hide();
            }
        });

        function showOtpAlert(message) {
            form.querySelectorAll('.alert.alert-danger').forEach(function (node) { node.remove(); });
            const alert = document.createElement('div');
            alert.className = 'alert alert-danger otp-alert';
            alert.setAttribute('role', 'alert');
            alert.textContent = message;
            form.querySelector('.otp-description').insertAdjacentElement('afterend', alert);
        }

        function applyOtpPage(html) {
            const returned = new DOMParser().parseFromString(html, 'text/html');
            const returnedForm = returned.querySelector('.otp-shell form');
            if (!returnedForm) {
                showOtpAlert('Verification could not be completed. Please try again.');
                return;
            }

            form.querySelectorAll('.alert, .otp-error').forEach(function (node) { node.remove(); });
            const description = form.querySelector('.otp-description');
            returnedForm.querySelectorAll(':scope > .alert').forEach(function (alert) {
                description.insertAdjacentElement('afterend', alert.cloneNode(true));
            });
            const returnedError = returnedForm.querySelector('.otp-error');
            const entry = form.querySelector('.otp-entry');
            if (returnedError && entry) entry.appendChild(returnedError.cloneNode(true));

            const returnedMeta = returned.querySelector('.otp-meta');
            const meta = document.querySelector('.otp-meta');
            if (returnedMeta && meta) meta.textContent = returnedMeta.textContent;

            const returnedDigits = returnedForm.querySelectorAll('.otp-digit');
            digitInputs.forEach(function (input, index) {
                const source = returnedDigits[index];
                if (!source) return;
                input.disabled = source.disabled;
                input.classList.toggle('is-invalid', source.classList.contains('is-invalid'));
            });

            const returnedVerify = returned.getElementById('otpVerifyButton');
            if (verifyButton && returnedVerify) verifyButton.disabled = returnedVerify.disabled;
            else if (verifyButton) verifyButton.disabled = false;

            const firstInvalid = form.querySelector('.otp-digit.is-invalid') || digitInputs[0];
            if (firstInvalid && !firstInvalid.disabled) firstInvalid.focus();
        }

        const countdown = document.getElementById('otpCountdown');
        const resendButton = document.getElementById('otpResendButton');
        const resendHint = document.getElementById('otpResendHint');
        const lockMessage = document.getElementById('otpLockMessage');
        const verifyButton = document.getElementById('otpVerifyButton');
        const expiresAt = Number(countdown?.dataset.expiresAt || 0)
            || Date.now() + ({{ (int) ($expiryMinutes ?? 10) }} * 60 * 1000);
        const resendAvailableAt = Number(@json($resendAvailableAtTimestampMs ?? 0));
        let lockedSeconds = Number(lockMessage?.dataset.remainingSeconds || 0);

        const formatTime = totalSeconds => {
            const minutes = Math.floor(totalSeconds / 60).toString().padStart(2, '0');
            const seconds = (totalSeconds % 60).toString().padStart(2, '0');
            return `${minutes}:${seconds}`;
        };
        const updateCountdowns = () => {
            const secondsRemaining = Math.max(0, Math.ceil((expiresAt - Date.now()) / 1000));
            const resendSeconds = Math.max(0, Math.ceil((resendAvailableAt - Date.now()) / 1000));
            const isLocked = lockedSeconds > 0;
            const codeExpired = secondsRemaining === 0;

            if (countdown) countdown.textContent = codeExpired ? 'Expired' : formatTime(secondsRemaining);
            if (codeExpired) {
                digitInputs.forEach(input => input.disabled = true);
                if (verifyButton) verifyButton.disabled = true;
            }

            if (!isLocked && !codeExpired && lockMessage) {
                digitInputs.forEach(input => input.disabled = false);
                if (verifyButton) verifyButton.disabled = false;
            }

            if (resendButton) resendButton.disabled = isLocked || resendSeconds > 0;
            if (resendHint) {
                if (isLocked) resendHint.textContent = `Resend available after lockout (${formatTime(lockedSeconds)}).`;
                else if (resendSeconds > 0) resendHint.textContent = `Resend available in ${formatTime(resendSeconds)}.`;
                else if (codeExpired) resendHint.textContent = 'Code expired. Request a new code to continue.';
                else resendHint.textContent = '';
            }

            if (isLocked) {
                lockedSeconds -= 1;
                if (lockedSeconds <= 0 && lockMessage) lockMessage.textContent = 'The lockout has ended. Resend a code to continue.';
            }
        };

        updateCountdowns();
        window.setInterval(updateCountdowns, 1000);
    })();
</script>
@endsection
