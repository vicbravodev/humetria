import { Link } from '@inertiajs/react';
import type { Inline } from '@/lib/assistant/markdown';

function renderInline(node: Inline, key: number) {
    switch (node.kind) {
        case 'strong':
            return (
                <strong key={key} className="font-semibold">
                    {node.text}
                </strong>
            );
        case 'em':
            return <em key={key}>{node.text}</em>;
        case 'code':
            return (
                <code
                    key={key}
                    className="rounded-mark bg-muted px-1 py-0.5 text-[0.9em]"
                >
                    {node.text}
                </code>
            );
        case 'link':
            return (
                <Link
                    key={key}
                    href={node.href}
                    className="rounded-sm font-medium text-primary underline underline-offset-4 hover:no-underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
                >
                    {node.text}
                </Link>
            );
        default:
            return node.text;
    }
}

/** The marks of a line of Humi's text: bold, code and links to the panel; plain words otherwise. */
export default function HumiMarkdownInlines({
    nodes,
}: {
    nodes: readonly Inline[];
}) {
    return <>{nodes.map(renderInline)}</>;
}
