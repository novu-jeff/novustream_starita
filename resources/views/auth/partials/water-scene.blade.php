@php($variant = $variant ?? 'page')
<div class="water-scene water-scene-{{ $variant }}" aria-hidden="true">
    @if($variant === 'page')
        <span class="water-bubble" style="--b-left: 3%; --b-bottom: -4%; --b-size: 22px; --b-dur: 12s; --b-delay: 0s; --b-drift: 18px;"></span>
        <span class="water-bubble" style="--b-left: 8%; --b-bottom: 6%; --b-size: 34px; --b-dur: 16s; --b-delay: 1.4s; --b-drift: -12px;"></span>
        <span class="water-bubble" style="--b-left: 13%; --b-bottom: -2%; --b-size: 18px; --b-dur: 11s; --b-delay: 2.8s; --b-drift: 10px;"></span>
        <span class="water-bubble" style="--b-left: 18%; --b-bottom: 10%; --b-size: 46px; --b-dur: 18s; --b-delay: .6s; --b-drift: -20px;"></span>
        <span class="water-bubble" style="--b-left: 24%; --b-bottom: 2%; --b-size: 26px; --b-dur: 14s; --b-delay: 3.6s; --b-drift: 14px;"></span>
        <span class="water-bubble" style="--b-left: 29%; --b-bottom: -6%; --b-size: 20px; --b-dur: 12.5s; --b-delay: 5.1s; --b-drift: -8px;"></span>
        <span class="water-bubble" style="--b-left: 35%; --b-bottom: 8%; --b-size: 40px; --b-dur: 17s; --b-delay: 2.1s; --b-drift: 22px;"></span>
        <span class="water-bubble" style="--b-left: 41%; --b-bottom: -3%; --b-size: 24px; --b-dur: 13.5s; --b-delay: 4.4s; --b-drift: -16px;"></span>
        <span class="water-bubble" style="--b-left: 47%; --b-bottom: 4%; --b-size: 30px; --b-dur: 15s; --b-delay: .9s; --b-drift: 11px;"></span>
        <span class="water-bubble" style="--b-left: 52%; --b-bottom: -5%; --b-size: 16px; --b-dur: 11.5s; --b-delay: 6.2s; --b-drift: -14px;"></span>
        <span class="water-bubble" style="--b-left: 58%; --b-bottom: 12%; --b-size: 52px; --b-dur: 19s; --b-delay: 3.2s; --b-drift: 18px;"></span>
        <span class="water-bubble" style="--b-left: 63%; --b-bottom: 1%; --b-size: 22px; --b-dur: 12.8s; --b-delay: 1.8s; --b-drift: -10px;"></span>
        <span class="water-bubble" style="--b-left: 69%; --b-bottom: 7%; --b-size: 38px; --b-dur: 16.5s; --b-delay: 5.6s; --b-drift: 13px;"></span>
        <span class="water-bubble" style="--b-left: 74%; --b-bottom: -2%; --b-size: 28px; --b-dur: 14.2s; --b-delay: .3s; --b-drift: -18px;"></span>
        <span class="water-bubble" style="--b-left: 79%; --b-bottom: 9%; --b-size: 18px; --b-dur: 11.8s; --b-delay: 4.8s; --b-drift: 9px;"></span>
        <span class="water-bubble" style="--b-left: 84%; --b-bottom: -4%; --b-size: 42px; --b-dur: 18.4s; --b-delay: 2.5s; --b-drift: -15px;"></span>
        <span class="water-bubble" style="--b-left: 89%; --b-bottom: 5%; --b-size: 24px; --b-dur: 13.2s; --b-delay: 6.8s; --b-drift: 20px;"></span>
        <span class="water-bubble" style="--b-left: 94%; --b-bottom: -1%; --b-size: 32px; --b-dur: 15.6s; --b-delay: 1.1s; --b-drift: -11px;"></span>
        <span class="water-bubble" style="--b-left: 6%; --b-bottom: 18%; --b-size: 16px; --b-dur: 10.5s; --b-delay: 7.4s; --b-drift: 8px;"></span>
        <span class="water-bubble" style="--b-left: 21%; --b-bottom: 22%; --b-size: 22px; --b-dur: 12.2s; --b-delay: 8.1s; --b-drift: -9px;"></span>
        <span class="water-bubble" style="--b-left: 38%; --b-bottom: 16%; --b-size: 18px; --b-dur: 11.2s; --b-delay: 7.8s; --b-drift: 12px;"></span>
        <span class="water-bubble" style="--b-left: 55%; --b-bottom: 20%; --b-size: 28px; --b-dur: 13.8s; --b-delay: 8.6s; --b-drift: -13px;"></span>
        <span class="water-bubble" style="--b-left: 72%; --b-bottom: 15%; --b-size: 20px; --b-dur: 10.8s; --b-delay: 7.1s; --b-drift: 15px;"></span>
        <span class="water-bubble" style="--b-left: 91%; --b-bottom: 19%; --b-size: 16px; --b-dur: 11.6s; --b-delay: 8.9s; --b-drift: -7px;"></span>

        <span class="water-droplet" style="--d-left: 14%; --d-dur: 8.5s; --d-delay: 0.4s;"><span class="water-ripple"></span></span>
        <span class="water-droplet" style="--d-left: 82%; --d-dur: 10s; --d-delay: 2.8s;"><span class="water-ripple"></span></span>
        <span class="water-droplet" style="--d-left: 48%; --d-dur: 9s; --d-delay: 5.2s;"><span class="water-ripple"></span></span>

        <span class="water-droplet water-droplet-top" style="--d-left: 8%; --d-dur: 4.8s; --d-delay: .2s;"></span>
        <span class="water-droplet water-droplet-top" style="--d-left: 16%; --d-dur: 5.2s; --d-delay: 1.8s;"></span>
        <span class="water-droplet water-droplet-top" style="--d-left: 22%; --d-dur: 5.6s; --d-delay: 1.4s;"></span>
        <span class="water-droplet water-droplet-top" style="--d-left: 34%; --d-dur: 4.4s; --d-delay: 2.2s;"></span>
        <span class="water-droplet water-droplet-top" style="--d-left: 46%; --d-dur: 5.1s; --d-delay: 2.6s;"></span>
        <span class="water-droplet water-droplet-top" style="--d-left: 61%; --d-dur: 6s; --d-delay: .8s;"></span>
        <span class="water-droplet water-droplet-top" style="--d-left: 74%; --d-dur: 4.9s; --d-delay: 1.1s;"></span>
        <span class="water-droplet water-droplet-top" style="--d-left: 92%; --d-dur: 5.4s; --d-delay: 2.9s;"></span>
    @endif

    <div class="water-waves water-waves-top">
        <svg class="water-wave water-wave-layer" viewBox="0 0 2880 120" preserveAspectRatio="none" focusable="false">
            <path d="M0 64C240 96 480 32 720 64s480 32 720 0 480-32 720 0 480 32 720 0V120H0Z" />
        </svg>
        <svg class="water-wave water-wave-layer water-wave-layer-2" viewBox="0 0 2880 120" preserveAspectRatio="none" focusable="false">
            <path d="M0 78C240 46 480 104 720 78s480-26 720 0 480 26 720 0 480-26 720 0V120H0Z" />
        </svg>
        <svg class="water-wave water-wave-layer water-wave-layer-3" viewBox="0 0 2880 120" preserveAspectRatio="none" focusable="false">
            <path d="M0 88C240 70 480 104 720 88s480-18 720 0 480 18 720 0 480-18 720 0V120H0Z" />
        </svg>
    </div>

    <div class="water-waves">
        <svg class="water-wave water-wave-layer" viewBox="0 0 2880 120" preserveAspectRatio="none" focusable="false">
            <path d="M0 64C240 96 480 32 720 64s480 32 720 0 480-32 720 0 480 32 720 0V120H0Z" />
        </svg>
        <svg class="water-wave water-wave-layer water-wave-layer-2" viewBox="0 0 2880 120" preserveAspectRatio="none" focusable="false">
            <path d="M0 78C240 46 480 104 720 78s480-26 720 0 480 26 720 0 480-26 720 0V120H0Z" />
        </svg>
        <svg class="water-wave water-wave-layer water-wave-layer-3" viewBox="0 0 2880 120" preserveAspectRatio="none" focusable="false">
            <path d="M0 88C240 70 480 104 720 88s480-18 720 0 480 18 720 0 480-18 720 0V120H0Z" />
        </svg>
    </div>
</div>
