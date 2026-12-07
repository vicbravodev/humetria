import type { PointerEvent as ReactPointerEvent } from 'react';
import { useCallback, useEffect, useRef, useState } from 'react';
import type { Point } from '@/lib/signature-stroke';
import {
    follow,
    MAX_LINES,
    MAX_POINTS,
    sameSize,
} from '@/lib/signature-stroke';

function sized(canvas: HTMLCanvasElement, rect: DOMRect) {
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
 * The lines stay inside the limits the server takes; a tap (a line of one point) is dropped. A pad that really changes size
 * (turning the phone) starts over, since its points were of the old size; a fraction of a pixel (the browser's bar) does not.
 */
export function useSignaturePad() {
    const canvas = useRef<HTMLCanvasElement>(null);
    // The gesture under way: the line being drawn last, and any it went on from (follow).
    const drawing = useRef<Point[][] | null>(null);
    const measured = useRef({ width: 0, height: 0 });
    const [lines, setLines] = useState<Point[][]>([]);
    const [box, setBox] = useState({ width: 0, height: 0 });

    // ponytail: a resize (turning the phone) clears the drawing instead of rescaling it.
    useEffect(() => {
        const element = canvas.current;

        if (element === null) {
            return;
        }

        const observer = new ResizeObserver(() => {
            const rect = element.getBoundingClientRect();

            // Resizing the canvas wipes it, even to the same size: only a new size does.
            if (sameSize(measured.current, rect)) {
                return;
            }

            measured.current = sized(element, rect);
            setBox(measured.current);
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
        drawing.current = [[pointOf(event)]];
    };

    const move = (event: ReactPointerEvent<HTMLCanvasElement>) => {
        const current = drawing.current;
        const last = current?.at(-1)?.at(-1);
        const point = pointOf(event);

        if (
            current !== null &&
            last !== undefined &&
            follow(lines, current, point)
        ) {
            segment(event.currentTarget, last, point);
        }
    };

    const up = () => {
        const current = drawing.current?.filter((line) => line.length >= 2);
        drawing.current = null;

        if (current !== undefined && current.length > 0) {
            setLines((drawn) => [...drawn, ...current]);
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
