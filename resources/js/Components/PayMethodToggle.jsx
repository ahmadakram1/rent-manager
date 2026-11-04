export default function PayMethodToggle({ methods, value, onChange }) {
    return (
        <div role="radiogroup" aria-label="طريقة التحصيل" className="flex h-[38px] rounded-lg border border-sand-deep bg-sand/50 p-0.5">
            {methods.map((method) => {
                const selected = value === method.value;

                return (
                    <button
                        key={method.value}
                        type="button"
                        role="radio"
                        aria-checked={selected}
                        onClick={() => onChange(method.value)}
                        className={`min-w-0 flex-1 rounded-md px-2 text-sm font-bold leading-none transition ${
                            selected ? 'bg-pine text-paper shadow-sm' : 'text-ink/80 hover:bg-white/80'
                        }`}
                    >
                        {method.label}
                    </button>
                );
            })}
        </div>
    );
}
