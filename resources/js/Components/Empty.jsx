export default function Empty({ title, body }) {
    return (
        <div className="rounded-2xl border border-dashed border-sand-deep bg-paper/70 px-4 py-10 text-center">
            <p className="text-lg font-semibold">{title}</p>
            {body ? <p className="help mt-1">{body}</p> : null}
        </div>
    );
}
