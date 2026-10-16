export default function Field({ label, error, required = false, children }) {
    return (
        <div className="block">
            <span className="mb-1.5 block text-sm font-medium text-ink">
                {label}
                {required ? <span className="ms-1 text-clay" aria-hidden="true">*</span> : null}
            </span>
            {children}
            {error ? <span className="mt-1.5 block text-sm font-medium text-clay">{error}</span> : null}
        </div>
    );
}
