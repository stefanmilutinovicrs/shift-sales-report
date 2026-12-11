interface Props {
    label: string;
    value: string;
    onChange: (value: string) => void;
}

export function SearchField({ label, value, onChange }: Props) {
    return (
        <input
            type="search"
            aria-label={label}
            placeholder={label}
            value={value}
            onChange={(event) => onChange(event.target.value)}
            className="w-full rounded-lg border border-line bg-panel px-4 py-2 text-sm placeholder:text-muted sm:w-64"
        />
    );
}
