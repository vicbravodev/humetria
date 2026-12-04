/** «nueva» beside the name of a tool added lately, in its family's color (the tools section and the menu). */
export default function ToolNewBadge() {
    return (
        <span
            data-test="tool-new"
            className="inline-block rounded-full bg-family px-1.5 text-caption font-semibold text-background"
        >
            nueva
        </span>
    );
}
