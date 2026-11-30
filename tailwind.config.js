/** @type {import('tailwindcss').Config} */
export default {
    theme: {
        extend: {
            colors: {
                // Surfaces: a warm off-white page with near-white glass cards
                canvas: '#EFECE7',
                surface: '#FAF9F7',
                ink: {
                    DEFAULT: '#17171B', // headings and primary typography
                    muted: '#85848A', // subtext, axis labels, captions
                },

                // Primary accent: the bright blue to cyan of the pill buttons
                brand: {
                    DEFAULT: '#2D7CF6',
                    cyan: '#14C8F5',
                    violet: '#5B5FEA',
                    soft: '#DCE8FD',
                    ink: '#1D4FB8',
                },

                // Card accents. The names are kept from the first palette so
                // existing classes keep working; lime is now mint.
                'accent-yellow': {
                    DEFAULT: '#FBE3A6', // peach to butter card
                    soft: '#FDF0CF',
                    ink: '#5E4710',
                },
                'accent-pink': {
                    DEFAULT: '#F7B6D6', // pink to lavender card
                    soft: '#FBDDEB',
                    ink: '#6B2A57',
                },
                'accent-lime': {
                    DEFAULT: '#7FDCC6', // mint card
                    soft: '#D3F0E8',
                    ink: '#14594B',
                },
                'accent-blue': {
                    DEFAULT: '#5B9DFF', // blue to cyan card
                    soft: '#DCE8FD',
                    ink: '#1D4FB8',
                },
            },

            backgroundImage: {
                'grad-blue': 'linear-gradient(135deg, #2D7CF6 0%, #14C8F5 100%)',
                'grad-pink': 'linear-gradient(135deg, #F7B6D6 0%, #C9B8F5 100%)',
                'grad-mint': 'linear-gradient(135deg, #BFE8DC 0%, #E3F3EE 100%)',
                'grad-peach': 'linear-gradient(135deg, #F9CDB8 0%, #FBE3A6 100%)',
                'grad-brand': 'linear-gradient(90deg, #e0946c 0%, #c06238 100%)',
                'grad-violet': 'linear-gradient(90deg, #5B5FEA 0%, #3F86F0 100%)',
                'grad-aqua': 'linear-gradient(90deg, #3DDCC4 0%, #6BE3D8 100%)',
            },

            borderRadius: {
                card: '1.5rem', // rounded-3xl, used on almost every card
                'card-lg': '2rem',
                pill: '9999px',
            },

            boxShadow: {
                soft: '0 2px 8px -2px rgb(22 22 26 / 0.06), 0 8px 24px -8px rgb(22 22 26 / 0.08)',
                'soft-lg':
                    '0 4px 12px -4px rgb(22 22 26 / 0.08), 0 20px 40px -12px rgb(22 22 26 / 0.12)',
                'soft-inner': 'inset 0 1px 2px rgb(22 22 26 / 0.06)',
            },

            spacing: {
                card: '1.25rem', // standard card padding
                'card-gap': '1rem', // gap between dashboard cards
            },
        },
    },
};
