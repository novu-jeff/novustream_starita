<script>
    window.WaterFill = function (loader) {
        const fill = loader.querySelector('.water-loader-fill');
        const minimumMs = 3000;
        const reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        let frame = 0;
        let started = 0;

        function levelFor(elapsed) {
            return 0.9 * (1 - Math.exp(-elapsed / 1500));
        }

        function paint(level) {
            fill.style.transform = 'translateY(' + ((1 - level) * 100).toFixed(2) + '%)';
        }

        return {
            start: function () {
                cancelAnimationFrame(frame);
                loader.classList.remove('is-complete');
                loader.hidden = false;
                started = performance.now();
                if (reduceMotion) {
                    paint(0.78);
                    return;
                }
                const tick = function (now) {
                    paint(levelFor(now - started));
                    frame = requestAnimationFrame(tick);
                };
                frame = requestAnimationFrame(tick);
            },
            untilReady: function () {
                const remaining = minimumMs - (performance.now() - started);
                if (remaining <= 0) return Promise.resolve();
                return new Promise(function (resolve) { setTimeout(resolve, remaining); });
            },
            complete: function () {
                const self = this;
                return this.untilReady().then(function () {
                    cancelAnimationFrame(frame);
                    frame = 0;
                    if (reduceMotion) {
                        paint(1);
                        return new Promise(function (resolve) { setTimeout(resolve, 160); });
                    }
                    const current = fill.style.transform;
                    loader.classList.add('is-complete');
                    fill.style.transform = current;
                    return new Promise(function (resolve) {
                        requestAnimationFrame(function () {
                            requestAnimationFrame(function () {
                                paint(1);
                                setTimeout(resolve, 480);
                            });
                        });
                    });
                });
            },
            hide: function () {
                cancelAnimationFrame(frame);
                frame = 0;
                loader.classList.remove('is-complete');
                loader.hidden = true;
                paint(0);
            }
        };
    };
</script>
