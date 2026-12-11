import type { Measure } from '@/types/report';

const OPTIONS: { value: Measure; label: string }[] = [
    { value: 'net', label: 'Net' },
    { value: 'gross', label: 'Gross' },
];

interface Props {
    value: Measure;
    onChange: (measure: Measure) => void;
}

export function MeasureToggle({ value, onChange }: Props) {
    return (
        <div role="group" aria-label="Amounts" className="inline-flex rounded-lg border border-line bg-panel p-1">
            {OPTIONS.map((option) => (
                <button
                    key={option.value}
                    type="button"
                    aria-pressed={option.value === value}
                    onClick={() => onChange(option.value)}
                    className="cursor-pointer rounded-md px-4 py-1.5 text-sm font-medium text-muted aria-pressed:bg-ink aria-pressed:text-panel"
                >
                    {option.label}
                </button>
            ))}
        </div>
    );
}
