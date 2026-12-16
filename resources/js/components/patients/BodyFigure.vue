<script setup lang="ts">
import { computed, ref } from 'vue';
import type { BodyMetric } from '@/types';

// A front view of the body (public/images/body-map.png) with the latest
// readings called out at the part of the body each comes from. Click a
// callout to select that measurement.
const props = defineProps<{
    metrics: BodyMetric[];
    selected: string | null;
    // Measurements to leave off the figure.
    hidden?: string[];
    // Show the range worth aiming for at each point, on an ideal body, with
    // the patient's own reading underneath.
    ideal?: boolean;
    // 'body' marks the measurements; 'organs' marks the four health scores on the organs they describe.
    view?: 'body' | 'organs';
    // A measurement lit from outside, such as the card the pointer is over.
    highlight?: string | null;
}>();

const emit = defineEmits<{ select: [key: string]; hover: [key: string | null] }>();

const BLUE = '#4a86e0';
const GREEN = '#3bb89a';

// How a reading sits against its standard range: the point on the body and
// the callout take this colour, and anything outside the range pulses.
const TONES = { good: '#2fa37a', warn: '#e8a020', bad: '#e0483e' } as const;
// The same tones, darker, for numbers written on white.
const TEXT_TONES = { good: '#1f8a64', warn: '#b87708', bad: '#c9342b' } as const;
const RANK = { good: 0, warn: 1, bad: 2 } as const;
type Tone = keyof typeof TONES;

// Everything is placed on the artwork's own pixel grid (864 wide), the image
// sitting at x=224. `dot` is the marked point on the body; `box` is the
// callout's [x, y, width] with a fixed height.
const BOX_H = 78;

type Callout = { key: string; label: string; box: readonly number[]; dot: readonly number[]; color: string; ownDot?: boolean };

const allCallouts: readonly Callout[] = [
    { key: 'height_cm', label: 'Height', box: [215, 12, 100], dot: [432, 50], color: BLUE },
    { key: 'weight_kg', label: 'Weight', box: [162, 185, 96], dot: [326, 286], color: BLUE },
    { key: 'waist_cm', label: 'Waist circumference', box: [60, 352, 172], dot: [431, 360], color: BLUE },
    { key: 'grip_right_kg', label: 'Grip strength, right hand', box: [36, 455, 184], dot: [271, 473], color: BLUE },
    { key: 'chair_stand_reps', label: '30-second chair stand', box: [93, 585, 172], dot: [379, 550], color: GREEN },
    { key: 'bp', label: 'Blood pressure', box: [596, 183, 232], dot: [541, 286], color: BLUE },
    { key: 'bmi', label: 'Body mass index', box: [652, 330, 176], dot: [490, 428], color: BLUE, ownDot: true },
    { key: 'grip_left_kg', label: 'Grip strength, left hand', box: [652, 455, 176], dot: [592, 473], color: BLUE },
    { key: 'walk_6min_m', label: '6-minute walk distance', box: [617, 600, 196], dot: [485, 550], color: GREEN },
];

// The health scores, each on the organ it describes.
const PEACH = '#d98862';
const organCallouts: readonly Callout[] = [
    { key: 'inflammatory_score', label: 'Immune · Inflammation', box: [14, 150, 200], dot: [436, 196], color: PEACH },
    { key: 'liver_gut_score', label: 'Liver & gut', box: [14, 300, 200], dot: [405, 300], color: PEACH },
    { key: 'recovery_score', label: 'Heart · Recovery', box: [650, 170, 200], dot: [458, 252], color: PEACH },
    { key: 'metabolic_score', label: 'Pancreas · Metabolic', box: [650, 310, 200], dot: [464, 318], color: PEACH },
];

// Each callout is at least as wide as its text, so nothing runs past the box.
const callouts = computed(() =>
    (props.view === 'organs' ? organCallouts : allCallouts)
        .filter((item) => !props.hidden?.includes(item.key))
        .map((item) => {
            const needed = Math.max(
                item.label.length * 8.6,
                ...[currentReading(item.key), idealReading(item.key) ?? currentReading(item.key)].flatMap(({ number, unit, note }) => [
                    number.length * 16 + unit.length * 10.5 + 8,
                    note.length * 6.6,
                ]),
            ) + 32;

            const width = Math.max(item.box[2], Math.ceil(needed));
            // A callout left of the body grows leftwards, keeping its right edge, so it never covers a hand or a leg.
            const onLeft = item.dot[0] > item.box[0] + item.box[2];
            // One right of the body grows rightwards but stays inside the picture.
            const x = onLeft ? Math.max(4, item.box[0] + item.box[2] - width) : Math.min(item.box[0], 860 - width);

            return { ...item, box: [x, item.box[1], width] as const };
        }),
);

const byKey = computed(() => Object.fromEntries(props.metrics.map((metric) => [metric.key, metric])));

// The tone of a callout, where its reading has a standard range. Blood
// pressure takes the worse of its two numbers, and weight follows body mass index.
function toneOf(key: string): Tone | null {
    // On the ideal body every point with a target is, by definition, within it.
    return props.ideal ? (hasIdeal(key) ? 'good' : null) : actualTone(key);
}

function actualTone(key: string): Tone | null {
    const own = (name: string): Tone | null => byKey.value[name]?.status?.tone ?? null;

    if (key === 'bp') {
        const [sys, dia] = [own('systolic_bp'), own('diastolic_bp')];

        return sys && dia ? (RANK[sys] >= RANK[dia] ? sys : dia) : (sys ?? dia);
    }

    // The health scores are read against fixed bands: under 35 needs attention, under 70 is fair.
    if (key.endsWith('_score')) {
        const score = byKey.value[key]?.value;

        return score === undefined ? null : score < 35 ? 'bad' : score < 70 ? 'warn' : 'good';
    }

    return key === 'weight_kg' ? own('bmi') : own(key);
}

const colorOf = (item: { key: string; color: string }): string => {
    const tone = toneOf(item.key);

    return tone ? TONES[tone] : item.color;
};

// Outside the standard range, so it draws the eye.
const isAlert = (key: string): boolean => {
    const tone = toneOf(key);

    return tone === 'warn' || tone === 'bad';
};

// Needs attention, the most serious tone: these blink and ping, where a
// reading that is only worth watching just breathes.
const isBad = (key: string): boolean => toneOf(key) === 'bad';

const textColor = (key: string): string => {
    const tone = toneOf(key);

    return tone ? TEXT_TONES[tone] : '#111c33';
};

const statusText = (key: string): string | null => {
    if (props.ideal && hasIdeal(key)) {
        return 'ideal range';
    }

    if (key === 'bp') {
        return byKey.value.systolic_bp?.status?.text ?? null;
    }

    if (key.endsWith('_score')) {
        return { good: 'Optimal', warn: 'Fair', bad: 'Needs attention' }[actualTone(key) ?? 'good'];
    }

    return (key === 'weight_kg' ? byKey.value.bmi : byKey.value[key])?.status?.text ?? null;
};

// Body mass index widens or narrows the figure, a little: about 1% of width
// per point above 22, between 4% narrower and 10% wider. The marked points
// move with it so they stay on the same part of the body.
const CENTRE_X = 436;
const bodyScale = computed(() => {
    // The ideal body is drawn at a body mass index of 22.
    const bmi = props.ideal ? null : byKey.value.bmi?.value;

    return bmi ? 1 + Math.min(0.1, Math.max(-0.04, (bmi - 22) * 0.01)) : 1;
});
const dotX = (x: number): number => CENTRE_X + (x - CENTRE_X) * bodyScale.value;
const dotOf = (item: { dot: readonly number[] }): [number, number] => [dotX(item.dot[0]), item.dot[1]];

// The waist band is drawn at the waist and grows with waist to height: 0.5
// is the healthy limit.
const waist = computed(() => {
    if (props.view === 'organs') {
        return null;
    }

    const metric = byKey.value.waist_cm;
    const height = byKey.value.height_cm?.value;

    if (!metric || !height) {
        return null;
    }

    // Ideal: half of height, the healthy limit.
    if (props.ideal) {
        return { rx: 62, color: TONES.good, pulse: false };
    }

    const ratio = metric.value / height;
    const tone = metric.status?.tone ?? null;

    return { rx: Math.min(98, Math.max(46, 62 * (ratio / 0.5))), color: tone ? TONES[tone] : BLUE, pulse: tone !== null && tone !== 'good' };
});

function day(date: string): string {
    return new Date(`${date}T00:00:00Z`).toLocaleDateString('en-GB', { day: 'numeric', month: 'short', year: 'numeric', timeZone: 'UTC' });
}

type Reading = { number: string; unit: string; note: string };

// Whether this point has a range worth aiming for. Blood pressure needs both numbers.
function hasIdeal(key: string): boolean {
    return idealReading(key) !== null;
}

// The ideal range at a point, with the patient's own reading as the note.
function idealReading(key: string): Reading | null {
    if (key === 'bp') {
        const [sys, dia] = [byKey.value.systolic_bp, byKey.value.diastolic_bp];

        return sys?.ideal && dia?.ideal
            ? { number: `${sys.ideal}/${dia.ideal.replace(/^[<≥]/, '')}`, unit: 'mmHg', note: `You: ${sys.value}/${dia.value}` }
            : null;
    }

    const metric = byKey.value[key];

    return metric?.ideal ? { number: metric.ideal, unit: metric.unit, note: `You: ${metric.value}` } : null;
}

// What is written at a point: the ideal range when showing the ideal body, else the latest reading.
function reading(key: string): Reading {
    return (props.ideal ? idealReading(key) : null) ?? currentReading(key);
}

// Ideal ranges are longer than a single number, so they are written smaller.
const numberSize = (key: string): number => (props.ideal && hasIdeal(key) ? 21 : 27);

function currentReading(key: string): Reading {
    if (key === 'bp') {
        const sys = byKey.value.systolic_bp;
        const dia = byKey.value.diastolic_bp;

        return sys && dia
            ? { number: `${sys.value}/${dia.value}`, unit: 'mmHg', note: day(sys.date) }
            : { number: '—', unit: '', note: 'Not recorded' };
    }

    const metric = byKey.value[key];

    return metric
        ? { number: String(metric.value), unit: metric.unit, note: day(metric.date) }
        : { number: '—', unit: '', note: 'Not recorded' };
}

// The point the pointer (or keyboard focus) is on, else the one lit from outside.
const hovered = ref<string | null>(null);
const active = computed(() => {
    const key = hovered.value ?? props.highlight ?? null;

    return key === 'systolic_bp' || key === 'diastolic_bp' ? 'bp' : key;
});

function hover(key: string | null): void {
    hovered.value = key;
    emit('hover', key);
}

// What the popup over the active point says: its status, the range worth
// aiming for, and how it has moved since the reading before.
const tip = computed(() => {
    const item = callouts.value.find((candidate) => candidate.key === active.value);

    if (!item) {
        return null;
    }

    const metric = byKey.value[item.key === 'bp' ? 'systolic_bp' : item.key];
    const aim = idealReading(item.key);
    const [before, latest] = metric ? metric.series.slice(-2) : [];
    const moved = before && latest ? Math.round((latest.value - before.value) * 100) / 100 : null;
    const lines = [
        statusText(item.key) ?? 'No standard range',
        aim ? `Aim for ${aim.number}${aim.unit ? ` ${aim.unit}` : ''}` : null,
        moved === null ? 'First reading' : moved === 0 ? `No change since ${day(before.date)}` : `${moved > 0 ? '▲ +' : '▼ '}${moved} since ${day(before.date)}`,
    ].filter((line): line is string => line !== null);
    const width = Math.max(190, ...lines.map((line) => line.length * 7.4 + 28));
    const height = 20 + lines.length * 21;
    const [bx, by, bw] = item.box;
    // Above the callout, or below it when there is no room.
    const y = by - height - 10 >= 0 ? by - height - 10 : by + BOX_H + 10;
    const x = Math.min(864 - width - 4, Math.max(4, bx + bw / 2 - width / 2));

    return { x, y, width, height, lines, key: item.key };
});

// Selecting blood pressure shows the systolic reading's history.
const target = (key: string) => (key === 'bp' ? 'systolic_bp' : key);
const isSelected = (key: string) => props.selected === target(key);

// The leader runs from the callout's near edge to the dot, stopping at the ring.
function leader(item: { box: readonly number[]; dot: readonly number[] }): { x1: number; y1: number; x2: number; y2: number } {
    const [bx, by, bw] = item.box;
    const [px, py] = dotOf(item);
    const x1 = px < bx ? bx : bx + bw;
    const y1 = by + BOX_H / 2;
    const [dx, dy] = [px - x1, py - y1];
    const length = Math.hypot(dx, dy);
    const stop = 20;

    return { x1, y1, x2: px - (dx / length) * stop, y2: py - (dy / length) * stop };
}
</script>

<template>
    <svg viewBox="0 0 864 925" class="h-auto w-full" role="group" aria-label="Body map">
        <defs>
            <filter id="callout-shadow" x="-10%" y="-10%" width="120%" height="130%">
                <feDropShadow dx="0" dy="3" stdDeviation="5" flood-color="#5b7394" flood-opacity="0.18" />
            </filter>
        </defs>

        <image
            href="/images/body-map.png?v=2"
            x="224"
            y="0"
            width="424"
            height="925"
            class="body-image"
            :style="{
                transformOrigin: `${CENTRE_X}px 0px`,
                transform: `scaleX(${bodyScale})`,
                // The artwork sits 7px or more inside its edges, so only the last few pixels are softened: hands and feet stay whole.
                maskImage: 'linear-gradient(to right, transparent, #000 1.5%, #000 98.5%, transparent), linear-gradient(to bottom, transparent, #000 1%, #000 99%, transparent)',
                maskComposite: 'intersect',
            }"
        />

        <!-- The waist, as a band that widens with waist to height. -->
        <ellipse
            v-if="waist"
            :cx="dotX(431)"
            cy="360"
            :rx="waist.rx"
            ry="24"
            :fill="waist.color"
            fill-opacity="0.16"
            :stroke="waist.color"
            stroke-width="3"
            stroke-dasharray="8 6"
            class="band"
            :class="{ pulse: waist.pulse }"
        />

        <g v-for="item in callouts" :key="`line-${item.key}`">
            <line
                :x1="leader(item).x1"
                :y1="leader(item).y1"
                :x2="leader(item).x2"
                :y2="leader(item).y2"
                :stroke="item.color"
                :stroke-width="active === item.key ? 4 : 2.2"
                stroke-dasharray="7 6"
                stroke-linecap="round"
                opacity="0.75"
            />
            <!-- Every point is drawn here; the cuff on the arm is part of the artwork and carries blood pressure's own. -->
            <template v-if="item.key !== 'bp'">
                <circle :cx="dotOf(item)[0]" :cy="dotOf(item)[1]" r="21" :fill="colorOf(item)" opacity="0.2" class="halo" :class="{ pulse: isAlert(item.key) }" />
                <circle :cx="dotOf(item)[0]" :cy="dotOf(item)[1]" r="11" :fill="colorOf(item)" stroke="white" stroke-width="5" />
            </template>
            <!-- The cuff is artwork, so blood pressure gets a glow over it. -->
            <circle
                v-else-if="toneOf('bp')"
                :cx="dotOf(item)[0]"
                :cy="dotOf(item)[1]"
                r="32"
                :fill="colorOf(item)"
                opacity="0.28"
                class="halo"
                :class="{ pulse: isAlert('bp') }"
            />
            <circle
                v-if="isSelected(item.key)"
                :cx="dotOf(item)[0]"
                :cy="dotOf(item)[1]"
                r="24"
                fill="none"
                :stroke="item.color"
                stroke-width="3"
            />
        </g>

        <g
            v-for="item in callouts"
            :key="item.key"
            class="cursor-pointer outline-none"
            role="button"
            tabindex="0"
            :aria-label="`${item.label}: ${reading(item.key).number} ${reading(item.key).unit}`"
            :aria-pressed="isSelected(item.key)"
            @click="$emit('select', target(item.key))"
            @pointerenter="hover(item.key)"
            @pointerleave="hover(null)"
            @focus="hover(item.key)"
            @blur="hover(null)"
            @keydown.enter.prevent="$emit('select', target(item.key))"
            @keydown.space.prevent="$emit('select', target(item.key))"
        >
            <title>{{ item.label }}: {{ reading(item.key).number }} {{ reading(item.key).unit }}{{ statusText(item.key) ? ` (${statusText(item.key)})` : '' }}</title>
            <rect
                :x="item.box[0]"
                :y="item.box[1]"
                :width="item.box[2]"
                :height="BOX_H"
                rx="14"
                fill="white"
                filter="url(#callout-shadow)"
                :stroke="isSelected(item.key) ? colorOf(item) : isAlert(item.key) ? colorOf(item) : '#d9e1ec'"
                :stroke-width="isSelected(item.key) || active === item.key ? 3 : isAlert(item.key) ? 2.5 : 1.5"
            />
            <rect
                v-if="toneOf(item.key)"
                :x="item.box[0] + 1"
                :y="item.box[1] + 12"
                width="5"
                :height="BOX_H - 24"
                rx="2.5"
                :fill="colorOf(item)"
            />
            <rect
                v-if="isBad(item.key)"
                :x="item.box[0]"
                :y="item.box[1]"
                :width="item.box[2]"
                :height="BOX_H"
                rx="14"
                fill="none"
                :stroke="colorOf(item)"
                stroke-width="4"
                class="blink-ring"
                aria-hidden="true"
            />
            <g v-if="isAlert(item.key)" aria-hidden="true">
                <circle
                    v-if="isBad(item.key)"
                    :cx="item.box[0] + item.box[2]"
                    :cy="item.box[1]"
                    r="11"
                    :fill="colorOf(item)"
                    class="ping"
                />
                <circle :cx="item.box[0] + item.box[2]" :cy="item.box[1]" r="11" :fill="colorOf(item)" stroke="white" stroke-width="3" />
                <text :x="item.box[0] + item.box[2]" :y="item.box[1] + 5.5" font-size="15" font-weight="700" fill="white" text-anchor="middle">!</text>
            </g>
            <text :x="item.box[0] + 14" :y="item.box[1] + 25" font-size="16.5" fill="#44546a">{{ item.label }}</text>
            <text :x="item.box[0] + 14" :y="item.box[1] + 54" :fill="textColor(item.key)" :class="{ blink: isBad(item.key) }">
                <tspan :font-size="numberSize(item.key)" font-weight="700">{{ reading(item.key).number }}</tspan>
                <tspan v-if="reading(item.key).unit" font-size="19" font-weight="500" dx="5">{{ reading(item.key).unit }}</tspan>
            </text>
            <text :x="item.box[0] + 14" :y="item.box[1] + 71" font-size="13" fill="#7a8799">{{ reading(item.key).note }}</text>
        </g>

        <!-- The popup over the point the pointer is on. -->
        <g v-if="tip" class="tip" pointer-events="none" aria-hidden="true">
            <rect :x="tip.x" :y="tip.y" :width="tip.width" :height="tip.height" rx="10" fill="#1c2a3f" opacity="0.95" />
            <text v-for="(line, index) in tip.lines" :key="index" :x="tip.x + 14" :y="tip.y + 24 + index * 21" font-size="14" :font-weight="index === 0 ? 700 : 400" fill="white">{{ line }}</text>
        </g>
    </svg>
</template>

<style scoped>
.tip {
    animation: tip-in 0.15s ease-out;
}

@keyframes tip-in {
    from {
        opacity: 0;
    }
    to {
        opacity: 1;
    }
}

.body-image {
    transition: transform 0.8s ease;
}

.band,
.halo {
    transform-box: fill-box;
    transform-origin: center;
}

/* Readings outside their range breathe, so they are noticed first. */
.pulse {
    animation: pulse 1.8s ease-in-out infinite;
}

@keyframes pulse {
    0%,
    100% {
        transform: scale(1);
        opacity: 0.2;
    }
    50% {
        transform: scale(1.35);
        opacity: 0.45;
    }
}

/* The value itself blinks, and the callout's border flashes with it. */
.blink {
    animation: blink 1.1s ease-in-out infinite;
}

.blink-ring {
    animation: blink-ring 1.1s ease-in-out infinite;
}

@keyframes blink {
    0%,
    100% {
        opacity: 1;
    }
    50% {
        opacity: 0.25;
    }
}

@keyframes blink-ring {
    0%,
    100% {
        opacity: 0;
    }
    50% {
        opacity: 0.9;
    }
}

/* A ring spreading out from the "!" badge, like a ping. */
.ping {
    transform-box: fill-box;
    transform-origin: center;
    animation: ping 1.4s ease-out infinite;
}

@keyframes ping {
    0% {
        transform: scale(1);
        opacity: 0.7;
    }
    100% {
        transform: scale(2.6);
        opacity: 0;
    }
}

/* With "reduce motion" on, nothing moves or grows, but the alerts still fade
   in and out, slowly, so a reading that needs attention is not missed. */
@media (prefers-reduced-motion: reduce) {
    .blink {
        animation: blink 2.4s ease-in-out infinite;
    }

    .blink-ring {
        animation: blink-ring 2.4s ease-in-out infinite;
    }

    .ping {
        animation: none;
        opacity: 0;
    }

    .pulse {
        animation: halo-fade 2.4s ease-in-out infinite;
    }

    .body-image {
        transition: none;
    }
}

@keyframes halo-fade {
    0%,
    100% {
        opacity: 0.15;
    }
    50% {
        opacity: 0.45;
    }
}
</style>
