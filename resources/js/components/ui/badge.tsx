import { Slot } from "@radix-ui/react-slot"
import { cva, type VariantProps } from "class-variance-authority"
import * as React from "react"

import { cn } from "@/lib/utils"

// A 26 px pill (the pill utility of app.css, DESIGN.md «Badges»): pill-lead-1.5 sets the 6 px dot concentric in the start's
// curve, (26 − 6) / 2 = 10 px; the text side adds the strip its round end hides, (1 − π/4) of the radius.
const badgeVariants = cva(
  "inline-flex pill-[26px] pill-lead-1.5 items-center justify-center gap-1.5 border text-caption w-fit whitespace-nowrap shrink-0 before:size-1.5 before:shrink-0 before:rounded-full before:content-[''] [&>svg]:size-3 [&>svg]:pointer-events-none focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring aria-invalid:border-destructive transition-[color,box-shadow] overflow-hidden",
  {
    variants: {
      variant: {
        // A soft fill and a dot carry the state; the text always names it.
        // Live: in progress, the one state in the accent.
        default:
          "border-transparent bg-accent text-primary before:bg-current",
        // Draft, closed, archived: the work is not moving.
        secondary:
          "border-transparent bg-secondary text-muted-foreground before:bg-current",
        // Up to date, done well.
        success:
          "border-transparent bg-risk-bajo-bg text-risk-bajo-fg before:bg-current",
        // Needs a look without alarm: missing contact, a trial ending.
        warning:
          "border-transparent bg-warning text-warning-foreground before:bg-current",
        // Expired, overdue, blocked.
        destructive:
          "border-transparent bg-risk-alto-bg text-risk-alto-fg before:bg-current",
        outline:
          "bg-card text-foreground before:bg-muted-foreground",
        // How many wait for the person (a tool of the portal, a list): a solid accent, no dot, its figures tabular.
        count:
          "min-w-[26px] border-transparent bg-primary px-2 text-primary-foreground tabular-nums before:hidden",
        // How many a group holds, with nothing to do about it (a column of a board).
        "count-muted":
          "min-w-[26px] border-transparent bg-muted px-2 text-muted-foreground tabular-nums before:hidden",
      },
    },
    defaultVariants: {
      variant: "default",
    },
  }
)

function Badge({
  className,
  variant,
  asChild = false,
  ...props
}: React.ComponentProps<"span"> &
  VariantProps<typeof badgeVariants> & { asChild?: boolean }) {
  const Comp = asChild ? Slot : "span"

  return (
    <Comp
      data-slot="badge"
      className={cn(badgeVariants({ variant }), className)}
      {...props}
    />
  )
}

export { Badge, badgeVariants }
