// Mirrors App\Intake\IntakeSchema::RELATIONSHIPS so the patient record and
// the intake form offer the same choices.
export const RELATIONSHIPS = [
    { value: 'spouse', label: 'Spouse / partner' },
    { value: 'parent', label: 'Parent' },
    { value: 'child', label: 'Son / daughter' },
    { value: 'sibling', label: 'Brother / sister' },
    { value: 'relative', label: 'Other relative' },
    { value: 'friend', label: 'Friend' },
    { value: 'guardian', label: 'Guardian' },
    { value: 'other', label: 'Other' },
];

// Older records hold free text; show it as written.
export const relationshipLabel = (value: string): string =>
    RELATIONSHIPS.find((item) => item.value === value)?.label ?? value;
