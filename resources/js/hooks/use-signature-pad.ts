import type { PointerEvent as ReactPointerEvent } from 'react';
import { useCallback, useEffect, useRef, useState } from 'react';
import type { Point } from '@/lib/signature-stroke';
import {
    MAX_LINES,
    MAX_POINTS,
    MAX_POINTS_PER_LINE,
} from '@/lib/signature-stroke';

/** Points closer than this (in pixels) to the last one add nothing to the drawing. */
const STEP = 2;

function sized(canvas: HTMLCanvasElement) {
    const rect = canvas.getBoundingClientRect();
    const ratio = window.devicePixelRatio || 1;
    canvas.width = Math.round(rect.width * ratio);
    canvas.height = Math.round(rect.height * ratio);
    const context = canvas.getContext('2d');
    context?.setTransform(ratio, 0, 0, ratio, 0, 0);

    return { width: rect.width, height: rect.height };
}

function pointOf(event: ReactPointerEvent<HTMLCanvasElement>): Point {
    const rect = event.currentTarget.getBoundingClientRect();

    return {
        x: Math.min(Math.max(event.clientX - rect.left, 0), rect.width),
        y: Math.min(Math.max(event.clientY - rect.top, 0), rect.height),
    };
}

function far(from: Point | undefined, to: Point) {
    return (
        from === undefined || Math.hypot(to.x - from.x, to.y - from.y) >= STEP
    );
}

function segment(canvas: HTMLCanvasElement, from: Point, to: Point) {
    const context = canvas.getContext('2d');

    if (context === null) {
        return;
    }

    context.strokeStyle = getComputedStyle(canvas).color;
    context.lineWidth = 2.5;
    context.lineCap = 'round';
    context.lineJoin = 'round';
    context.beginPath();
    context.moveTo(from.x, from.y);
    context.lineTo(to.x, to.y);
    context.stroke();
}

/**
 * Drawing on a canvas with the finger, a pen or the mouse (pointer events): only where it passed, never pressure or time.
 * The lines stay inside the limits the server takes; a tap (a line of one point) is dropped. A pad that changes size starts
 * over, since its points were of the old size.
 */
export function useSignaturePad() {
    const canvas = useRef<HTMLCanvasElement>(null);
    const drawing = useRef<Point[] | null>(null);
    const [lines, setLines] = useState<Point[][]>([]);
    const [box, setBox] = useState({ width: 0, height: 0 });

    // ponytail: a resize (turning the phone) clears the drawing instead of rescaling it.
    useEffect(() => {
        const element = canvas.current;

        if (element === null) {
            return;
        }

        const observer = new ResizeObserver(() => {
            setBox(sized(element));
            setLines([]);
        });
        observer.observe(element);

        return () => observer.disconnect();
    }, []);

    const total = lines.reduce((sum, line) => sum + line.length, 0);

    const down = (event: ReactPointerEvent<HTMLCanvasElement>) => {
        if (lines.length >= MAX_LINES || total >= MAX_POINTS) {
            return;
        }

        event.currentTarget.setPointerCapture(event.pointerId);
        drawing.current = [pointOf(event)];
    };

    const move = (event: ReactPointerEvent<HTMLCanvasElement>) => {
        const line = drawing.current;
        const point = pointOf(event);
        const last = line?.at(-1);

        if (
            line === null ||
            last === undefined ||
            !far(last, point) ||
            line.length >= MAX_POINTS_PER_LINE ||
            total + line.length >= MAX_POINTS
        ) {
            return;
        }

        line.push(point);
        segment(event.currentTarget, last, point);
    };

    const up = () => {
        const line = drawing.current;
        drawing.current = null;

        if (line !== null && line.length >= 2) {
            setLines((drawn) => [...drawn, line]);
        }
    };

    const clear = useCallback(() => {
        const element = canvas.current;
        element
            ?.getContext('2d')
            ?.clearRect(0, 0, element.width, element.height);
        drawing.current = null;
        setLines([]);
    }, []);

    return {
        canvas,
        lines,
        box,
        clear,
        handlers: {
            onPointerDown: down,
            onPointerMove: move,
            onPointerUp: up,
            onPointerCancel: up,
        },
    };
}
