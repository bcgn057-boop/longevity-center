// Clinical calculators. Everything runs in the browser: nothing typed here is
// sent anywhere or saved. Results support, and do not replace, clinical judgement.

export type Unit = { label: string; factor: number };

export type Field = {
    key: string;
    label: string;
    // The first unit is the default; `factor` converts it to the unit the formula uses.
    units: Unit[];
    optional?: boolean;
    hint?: string;
    // The biomarker code this field can be filled from.
    code?: string;
};

export type Output = {
    label: string;
    value: number | null;
    digits?: number;
    unit?: string;
    note?: string;
};

export type Sex = 'women' | 'men';

export type Values = Record<string, number | null>;

export type Calculator = {
    key: string;
    title: string;
    blurb: string;
    fields: Field[];
    // An extra drop-down (e.g. which unit to show the result in).
    choice?: { key: string; label: string; options: string[] };
    compute: (values: Values, choice: string, sex: Sex) => Output[];
    formula: { label: string; href: string };
};

const u = (label: string, factor = 1): Unit => ({ label, factor });
const ok = (n: number | null | undefined): n is number => typeof n === 'number' && Number.isFinite(n) && n > 0;

export const calculators: Calculator[] = [
    {
        key: 'homa',
        title: 'Insulin resistance (HOMA-IR)',
        blurb: 'From a fasting insulin and glucose taken from the same sample. Add triglycerides for the TyG index.',
        fields: [
            { key: 'insulin', label: 'Fasting insulin', units: [u('µIU/mL'), u('pmol/L', 1 / 6.945)], code: 'insulin_fasting' },
            { key: 'glucose', label: 'Fasting glucose', units: [u('mg/dL'), u('mmol/L', 18.016)], code: 'glucose_fasting' },
            { key: 'tg', label: 'Fasting triglycerides (optional)', units: [u('mg/dL'), u('mmol/L', 88.57)], optional: true, code: 'triglycerides' },
        ],
        compute: ({ insulin, glucose, tg }) => [
            {
                label: 'HOMA-IR',
                value: ok(insulin) && ok(glucose) ? (insulin * glucose) / 405 : null,
                digits: 2,
                note: "No cut-off applied: use your lab's reference.",
            },
            { label: 'QUICKI', value: ok(insulin) && ok(glucose) ? 1 / (Math.log10(insulin) + Math.log10(glucose)) : null, digits: 3 },
            { label: 'TyG index', value: ok(tg) && ok(glucose) ? Math.log((tg * glucose) / 2) : null, digits: 2 },
        ],
        formula: { label: 'calculator.academy: insulin resistance index', href: 'https://calculator.academy/insulin-resistance-index-calculator/' },
    },
    {
        key: 'ldl',
        title: 'LDL (Sampson-NIH)',
        blurb: 'Calculated LDL, from a standard lipid panel. Valid for triglycerides up to 800 mg/dL.',
        fields: [
            { key: 'tc', label: 'Total cholesterol', units: [u('mg/dL'), u('mmol/L', 38.67)], code: 'total_cholesterol' },
            { key: 'hdl', label: 'HDL cholesterol', units: [u('mg/dL'), u('mmol/L', 38.67)], code: 'hdl_c' },
            { key: 'tg', label: 'Triglycerides', units: [u('mg/dL'), u('mmol/L', 88.57)], code: 'triglycerides' },
        ],
        choice: { key: 'result', label: 'Show result in', options: ['mg/dL', 'mmol/L'] },
        compute: ({ tc, hdl, tg }, choice) => {
            const out = (mg: number | null) => (mg === null ? null : choice === 'mmol/L' ? mg / 38.67 : mg);
            const nonHdl = ok(tc) && ok(hdl) ? tc - hdl : null;
            const valid = nonHdl !== null && ok(tg) && tg < 800;
            const ldl = valid ? tc! / 0.948 - hdl! / 0.971 - (tg! / 8.56 + (tg! * nonHdl) / 2140 - (tg! * tg!) / 16100) - 9.44 : null;

            return [
                { label: 'LDL cholesterol', value: out(ldl), digits: choice === 'mmol/L' ? 2 : 0, unit: choice, note: ok(tg) && tg >= 800 ? 'Not valid: triglycerides are 800 mg/dL or more.' : undefined },
                { label: 'Non-HDL cholesterol', value: out(nonHdl), digits: choice === 'mmol/L' ? 2 : 0, unit: choice },
            ];
        },
        formula: { label: 'calculator.academy: Sampson-NIH LDL cholesterol', href: 'https://calculator.academy/sampson-nih-ldl-cholesterol-calculator/' },
    },
    {
        key: 'freet',
        title: 'Free testosterone (Vermeulen)',
        blurb: 'Estimated from total testosterone, SHBG and albumin. A model-based estimate.',
        fields: [
            { key: 'tt', label: 'Total testosterone', units: [u('nmol/L'), u('ng/dL', 0.03467)], code: 'testosterone_total' },
            { key: 'shbg', label: 'SHBG', units: [u('nmol/L')], code: 'shbg' },
            { key: 'alb', label: 'Albumin', units: [u('g/L'), u('g/dL', 10)], optional: true, hint: 'If unknown, 43 g/L is the usual assumption.', code: 'albumin' },
        ],
        choice: { key: 'result', label: 'Show result in', options: ['pg/mL', 'nmol/L'] },
        compute: ({ tt, shbg, alb }, choice) => {
            if (!ok(tt) || !ok(shbg)) {
                return [
                    { label: 'Free testosterone', value: null },
                    { label: 'Free as % of total', value: null },
                ];
            }

            // Vermeulen 1999: testosterone binds SHBG (K = 1e9 L/mol) and albumin (K = 3.6e4 L/mol).
            const kShbg = 1e9;
            const kAlb = 3.6e4;
            const albumin = (ok(alb) ? alb : 43) / 69000; // mol/L
            const total = tt * 1e-9;
            const sites = shbg * 1e-9;
            const a = 1 + kAlb * albumin;
            const b = a + kShbg * (sites - total);
            const free = (-b + Math.sqrt(b * b + 4 * a * kShbg * total)) / (2 * a * kShbg); // mol/L
            const nmol = free * 1e9;

            return [
                { label: 'Free testosterone', value: choice === 'pg/mL' ? nmol * 288.42 : nmol, digits: choice === 'pg/mL' ? 1 : 3, unit: choice },
                { label: 'Free as % of total', value: (nmol / tt) * 100, digits: 2, unit: '%' },
            ];
        },
        formula: { label: 'calculator.academy: free testosterone', href: 'https://calculator.academy/free-testosterone-level-calculator/' },
    },
    {
        key: 'fai',
        title: 'Free androgen index (FAI)',
        blurb: 'Total testosterone relative to SHBG. Shown as a %, but it is not the percentage of free testosterone.',
        fields: [
            { key: 'tt', label: 'Total testosterone', units: [u('nmol/L'), u('ng/dL', 0.03467)], code: 'testosterone_total' },
            { key: 'shbg', label: 'SHBG', units: [u('nmol/L')], code: 'shbg' },
        ],
        compute: ({ tt, shbg }) => [
            { label: 'FAI', value: ok(tt) && ok(shbg) ? (tt / shbg) * 100 : null, digits: 1, note: "No universal cut-off: use your lab's interval." },
        ],
        formula: { label: 'calculator.academy: free androgen index', href: 'https://calculator.academy/free-androgen-index-calculator/' },
    },
    {
        key: 'iron',
        title: 'Iron profile',
        blurb: 'Total iron-binding capacity and transferrin saturation from serum iron and UIBC or TIBC.',
        fields: [
            { key: 'iron', label: 'Serum iron', units: [u('µg/dL'), u('µmol/L', 5.585)], code: 'iron_serum' },
            { key: 'uibc', label: 'UIBC (or leave empty and give TIBC)', units: [u('µg/dL'), u('µmol/L', 5.585)], optional: true, code: 'uibc' },
            { key: 'tibc', label: 'TIBC (or leave empty and give UIBC)', units: [u('µg/dL'), u('µmol/L', 5.585)], optional: true, code: 'tibc' },
        ],
        compute: ({ iron, uibc, tibc }) => {
            const total = ok(tibc) ? tibc : ok(iron) && ok(uibc) ? iron + uibc : null;
            const unbound = ok(uibc) ? uibc : ok(total) && ok(iron) ? total - iron : null;

            return [
                { label: 'TIBC', value: total, digits: 0, unit: 'µg/dL' },
                { label: 'UIBC', value: unbound, digits: 0, unit: 'µg/dL' },
                { label: 'Transferrin saturation', value: ok(iron) && ok(total) ? (iron / total) * 100 : null, digits: 1, unit: '%' },
            ];
        },
        formula: { label: 'calculator.academy: iron profile', href: 'https://calculator.academy/iron-profile-calculator/' },
    },
    {
        key: 'nlr',
        title: 'Neutrophil ratios (NLR)',
        blurb: 'Inflammation and immune-ageing marker from a blood count. Use absolute counts in one unit.',
        fields: [
            { key: 'neut', label: 'Neutrophils (absolute)', units: [u('cells/µL')], code: 'neutrophils_abs' },
            { key: 'lymph', label: 'Lymphocytes (absolute)', units: [u('cells/µL')], code: 'lymphocytes_abs' },
            { key: 'mono', label: 'Monocytes (absolute, optional)', units: [u('cells/µL')], optional: true, code: 'monocytes_abs' },
        ],
        compute: ({ neut, lymph, mono }) => [
            { label: 'Neutrophil-to-lymphocyte ratio', value: ok(neut) && ok(lymph) ? neut / lymph : null, digits: 2 },
            { label: 'Lymphocyte-to-monocyte ratio', value: ok(lymph) && ok(mono) ? lymph / mono : null, digits: 2 },
        ],
        formula: { label: 'Exploration of Immunology: neutrophil ratios', href: 'https://www.explorationpub.com/Journals/ei/Article/1003200' },
    },
    {
        key: 'whr',
        title: 'Waist-to-hip ratio',
        blurb: 'Central fat distribution. Adults only; not for use in pregnancy.',
        fields: [
            { key: 'waist', label: 'Waist circumference', units: [u('cm'), u('in', 2.54)] },
            { key: 'hip', label: 'Hip circumference', units: [u('cm'), u('in', 2.54)] },
            { key: 'height', label: 'Height (optional)', units: [u('cm'), u('in', 2.54)], optional: true },
        ],
        compute: ({ waist, hip, height }, _choice, sex) => {
            const ratio = ok(waist) && ok(hip) ? waist / hip : null;
            const limit = sex === 'women' ? 0.85 : 0.9;

            return [
                {
                    label: 'Waist-to-hip ratio',
                    value: ratio,
                    digits: 2,
                    note: ratio === null ? undefined : `${ratio >= limit ? 'At or above' : 'Below'} the WHO ${limit.toFixed(2)} limit for ${sex}.`,
                },
                { label: 'Waist-to-height ratio', value: ok(waist) && ok(height) ? waist / height : null, digits: 2 },
            ];
        },
        formula: { label: 'calculator.academy: waist-to-hip ratio', href: 'https://calculator.academy/waist-to-hip-ratio-calculator-2/' },
    },
    {
        key: 'cortisol',
        title: 'Cortisol / DHEA ratio',
        blurb: 'Serum or plasma cortisol against unconjugated DHEA (not DHEA-S), as a molar ratio.',
        fields: [
            { key: 'cortisol', label: 'Cortisol', units: [u('nmol/L'), u('µg/dL', 27.59)], code: 'cortisol_am' },
            { key: 'dhea', label: 'DHEA (unconjugated)', units: [u('nmol/L'), u('ng/dL', 0.03467), u('ng/mL', 3.467)], code: 'dhea_unconjugated' },
        ],
        compute: ({ cortisol, dhea }) => [
            { label: 'Cortisol / DHEA', value: ok(cortisol) && ok(dhea) ? cortisol / dhea : null, digits: 1, note: "No universal cut-off: use your lab's interval." },
        ],
        formula: { label: 'calculator.academy: cortisol/DHEA ratio', href: 'https://calculator.academy/cortisol-dhea-ratio-calculator/' },
    },
];

export function format(output: Output): string {
    return output.value === null ? '—' : `${output.value.toFixed(output.digits ?? 2)}${output.unit ? ` ${output.unit}` : ''}`;
}
