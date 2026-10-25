import { useEffect, useRef, useState } from 'react';
import { btnOutline } from '../lib/ui';

export default function SignaturePad({ label = 'التوقيع', optional = false, onChange, error, roomy = false }) {
    const canvasRef = useRef(null);
    const emptyRef = useRef('');
    const drawing = useRef(false);
    const drawn = useRef(false);
    const [fileError, setFileError] = useState('');

    const paintSetup = () => {
        const canvas = canvasRef.current;
        if (!canvas) {
            return null;
        }

        const ratio = window.devicePixelRatio || 1;
        const width = canvas.offsetWidth;
        const height = canvas.offsetHeight;
        canvas.width = width * ratio;
        canvas.height = height * ratio;
        const context = canvas.getContext('2d');
        context.setTransform(ratio, 0, 0, ratio, 0, 0);
        context.fillStyle = '#ffffff';
        context.fillRect(0, 0, width, height);
        context.lineWidth = 2.6;
        context.lineCap = 'round';
        context.lineJoin = 'round';
        context.strokeStyle = '#143D2E';
        emptyRef.current = canvas.toDataURL('image/png');

        return context;
    };

    useEffect(() => {
        const canvas = canvasRef.current;
        if (!canvas) {
            return undefined;
        }

        let lastSize = '';
        const fit = () => {
            if (drawn.current || canvas.offsetWidth === 0) {
                return;
            }
            const size = `${canvas.offsetWidth}x${canvas.offsetHeight}`;
            if (size === lastSize) {
                return;
            }
            lastSize = size;
            paintSetup();
        };

        fit();
        const observer = new ResizeObserver(fit);
        observer.observe(canvas);

        return () => observer.disconnect();
    }, []);

    const point = (event) => {
        const rect = canvasRef.current.getBoundingClientRect();

        return {
            x: event.clientX - rect.left,
            y: event.clientY - rect.top,
        };
    };

    const start = (event) => {
        event.preventDefault();
        canvasRef.current.setPointerCapture(event.pointerId);
        drawing.current = true;
        const context = canvasRef.current.getContext('2d');
        const current = point(event);
        context.beginPath();
        context.moveTo(current.x, current.y);
    };

    const move = (event) => {
        if (!drawing.current) {
            return;
        }

        event.preventDefault();
        const context = canvasRef.current.getContext('2d');
        const current = point(event);
        context.lineTo(current.x, current.y);
        context.stroke();
    };

    const finish = () => {
        if (!drawing.current) {
            return;
        }

        drawing.current = false;
        const value = canvasRef.current.toDataURL('image/png');
        const empty = value === emptyRef.current;
        drawn.current = !empty;
        onChange(empty ? '' : value);
    };

    const clear = () => {
        drawn.current = false;
        setFileError('');
        paintSetup();
        onChange('');
    };

    const upload = (event) => {
        const file = event.target.files?.[0];
        event.target.value = '';
        if (!file) {
            return;
        }

        if (!['image/png', 'image/jpeg', 'image/webp'].includes(file.type) || file.size > 4 * 1024 * 1024) {
            setFileError('ارفع صورة PNG أو JPG أصغر من ٤ ميغابايت.');
            return;
        }

        setFileError('');

        const reader = new FileReader();
        reader.onload = () => {
            const image = new Image();
            image.onload = () => {
                const context = paintSetup();
                const canvas = canvasRef.current;
                if (!context || !canvas) {
                    return;
                }

                const width = canvas.offsetWidth;
                const height = canvas.offsetHeight;
                const scale = Math.min(width / image.width, height / image.height);
                const drawnWidth = image.width * scale;
                const drawnHeight = image.height * scale;
                context.drawImage(image, (width - drawnWidth) / 2, (height - drawnHeight) / 2, drawnWidth, drawnHeight);
                drawn.current = true;
                onChange(canvas.toDataURL('image/png'));
            };
            image.src = String(reader.result);
        };
        reader.readAsDataURL(file);
    };

    return (
        <div>
            <div className="mb-2 flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
                <span className="font-bold">
                    {label}
                    {optional ? <span className="text-sm font-bold text-muted"> — اختياري</span> : <span className="ms-1 text-clay" aria-hidden="true">*</span>}
                </span>
                <span className="flex flex-wrap gap-2">
                    <label className={`${btnOutline} min-h-11 cursor-pointer`}>
                        رفع صورة
                        <input type="file" accept="image/png,image/jpeg,image/webp" className="hidden" onChange={upload} />
                    </label>
                    <button type="button" onClick={clear} className={`${btnOutline} min-h-11`}>
                        مسح
                    </button>
                </span>
            </div>
            <p className="help mb-2">ارسم بالإصبع داخل المربع، أو ارفع صورة التوقيع.</p>
            <canvas
                ref={canvasRef}
                className={`w-full touch-none rounded-2xl border border-sand-deep bg-white ${roomy ? 'h-52 sm:h-64' : 'h-36 sm:h-44'}`}
                onPointerDown={start}
                onPointerMove={move}
                onPointerUp={finish}
                onPointerCancel={finish}
            />
            {error || fileError ? <p className="mt-2 text-sm font-bold text-clay">{error || fileError}</p> : null}
        </div>
    );
}
