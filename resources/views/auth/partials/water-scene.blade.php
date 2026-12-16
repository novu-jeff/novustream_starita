@php($variant = $variant ?? 'page')
<div class="water-scene water-scene-{{ $variant }}" aria-hidden="true">
    @if($variant === 'page')
        <span class="water-bubble" style="--b-left: 7%; --b-size: 9px; --b-dur: 15s; --b-delay: 0s;"></span>
        <span class="water-bubble" style="--b-left: 18%; --b-size: 14px; --b-dur: 18s; --b-delay: 3s;"></span>
        <span class="water-bubble" style="--b-left: 78%; --b-size: 8px; --b-dur: 13s; --b-delay: 1.5s;"></span>
        <span class="water-bubble" style="--b-left: 88%; --b-size: 16px; --b-dur: 19s; --b-delay: 5s;"></span>
        <span class="water-bubble" style="--b-left: 64%; --b-size: 11px; --b-dur: 16s; --b-delay: 7s;"></span>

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

        <svg class="faucet-animation faucet-top" viewBox="0 0 160 200" focusable="false">
            <path class="faucet-body" d="M18 72h50M68 40v40" />
            <path class="faucet-handle" d="M52 28h32M68 28v12" />
            <path class="faucet-spout" d="M68 80h50a16 16 0 0 1 16 16v12" />
            <path class="faucet-stream faucet-stream-body" d="M140 118c4 34-8 62-2 92" />
            <path class="faucet-stream" d="M140 118c4 34-8 62-2 92" />
            <circle class="faucet-drip" cx="136" cy="168" r="3.2" />
            <circle class="faucet-drip faucet-drip-2" cx="148" cy="154" r="2.4" />
            <ellipse class="faucet-splash" cx="136" cy="204" rx="20" ry="5" />
        </svg>

        <svg class="faucet-animation" viewBox="0 0 160 200" focusable="false">
            <path class="faucet-body" d="M18 72h50M68 40v40" />
            <path class="faucet-handle" d="M52 28h32M68 28v12" />
            <path class="faucet-spout" d="M68 80h50a16 16 0 0 1 16 16v12" />
            <path class="faucet-stream faucet-stream-body" d="M140 118c4 34-8 62-2 92" />
            <path class="faucet-stream" d="M140 118c4 34-8 62-2 92" />
            <circle class="faucet-drip" cx="136" cy="168" r="3.2" />
            <circle class="faucet-drip faucet-drip-2" cx="148" cy="154" r="2.4" />
            <ellipse class="faucet-splash" cx="136" cy="204" rx="20" ry="5" />
        </svg>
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
