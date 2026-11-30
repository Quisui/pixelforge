import { createSharedComposable, useEventListener } from '@vueuse/core';
import { computed, onMounted, onScopeDispose, ref, watch } from 'vue';
import { useGenerationUi } from '@/composables/useGenerationUi';

type HudSound = 'submit' | 'succeeded' | 'failed' | 'credits';

const tones = {
    submit: [440],
    succeeded: [523.25, 659.25],
    failed: [174.61],
    credits: [880, 1046.5],
} satisfies Record<HudSound, number[]>;

export const useHudSound = createSharedComposable(() => {
    const { reduced: blocked } = useGenerationUi();
    const preference = ref(false);
    const enabled = computed(() => preference.value && !blocked.value);
    let context: AudioContext | undefined;

    onMounted(() => {
        try {
            preference.value = localStorage.getItem('hud-sound') === 'on';
        } catch {
            preference.value = false;
        }
    });

    function unlock(event: Event): void {
        if (
            !event.isTrusted ||
            !enabled.value ||
            typeof AudioContext === 'undefined'
        )
            return;
        try {
            context ??= new AudioContext();
            void context.resume().catch(() => {});
        } catch {
            // Audio is optional when the browser cannot open an output device.
        }
    }

    useEventListener('pointerdown', unlock, { capture: true });
    useEventListener('keydown', unlock, { capture: true });

    function toggle(event: Event): void {
        if (blocked.value) return;
        preference.value = !preference.value;
        try {
            localStorage.setItem('hud-sound', preference.value ? 'on' : 'off');
        } catch {
            // Keep the toggle usable when storage is unavailable.
        }
        unlock(event);
    }

    function play(sound: HudSound): void {
        if (!enabled.value || context?.state !== 'running') return;
        const audio = context;
        tones[sound].forEach((frequency, index) => {
            const start = audio.currentTime + index * 0.14;
            const oscillator = audio.createOscillator();
            const gain = audio.createGain();
            oscillator.type = 'sine';
            oscillator.frequency.value = frequency;
            gain.gain.setValueAtTime(0, start);
            gain.gain.linearRampToValueAtTime(0.025, start + 0.01);
            gain.gain.exponentialRampToValueAtTime(0.0001, start + 0.12);
            oscillator.connect(gain);
            gain.connect(audio.destination);
            oscillator.onended = () => {
                oscillator.disconnect();
                gain.disconnect();
            };
            oscillator.start(start);
            oscillator.stop(start + 0.13);
        });
    }

    watch(
        enabled,
        (value) => {
            if (!value && context) {
                void context.close().catch(() => {});
                context = undefined;
            }
        },
        { flush: 'sync' },
    );
    onScopeDispose(() => {
        void context?.close().catch(() => {});
    });

    return { enabled, blocked, toggle, play };
});
