export type Tone = 'yellow' | 'pink' | 'lime' | 'blue' | 'neutral';

export const toneSurface: Record<Tone, string> = {
    yellow: 'bg-grad-peach text-accent-yellow-ink',
    pink: 'bg-grad-pink text-accent-pink-ink',
    lime: 'bg-grad-mint text-accent-lime-ink',
    blue: 'bg-grad-blue text-white',
    neutral: 'bg-surface text-ink',
};

export const tonePill: Record<Tone, string> = {
    yellow: 'bg-accent-yellow-soft text-accent-yellow-ink',
    pink: 'bg-accent-pink-soft text-accent-pink-ink',
    lime: 'bg-accent-lime-soft text-accent-lime-ink',
    blue: 'bg-accent-blue-soft text-accent-blue-ink',
    neutral: 'bg-white text-ink',
};

export const toneDot: Record<Tone, string> = {
    yellow: 'bg-accent-yellow',
    pink: 'bg-accent-pink',
    lime: 'bg-accent-lime',
    blue: 'bg-accent-blue',
    neutral: 'bg-ink-muted',
};
