export default function EarlyDueMarker({ charge }) {
    if (!charge?.paid_before_due) {
        return null;
    }

    return (
        <span className="early-due">
            <span className="early-due-dot" aria-hidden="true" />
            لم يحين موعدها بعد
        </span>
    );
}
