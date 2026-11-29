import { Slot } from "@radix-ui/react-slot"
import { Check } from "lucide-react"
import { cva, type VariantProps } from "class-variance-authority"
import * as React from "react"

import { Spinner } from "@/components/ui/spinner"
import { cn } from "@/lib/utils"

const buttonVariants = cva(
  "inline-flex items-center justify-center gap-2 whitespace-nowrap rounded-md text-base font-medium transition-[color,background-color,border-color,box-shadow,transform] duration-fast ease-out active:scale-[0.97] motion-reduce:active:scale-100 disabled:pointer-events-none disabled:opacity-50 [&_svg]:pointer-events-none [&_svg:not([class*='size-'])]:size-4 [&_svg]:shrink-0 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring aria-invalid:border-destructive",
  {
    variants: {
      variant: {
        default:
          "bg-primary text-primary-foreground hover:brightness-[1.07]",
        destructive:
          "bg-destructive text-on-destructive hover:brightness-[1.07]",
        outline:
          "border border-input bg-card hover:bg-accent hover:text-accent-foreground",
        secondary:
          "bg-secondary text-secondary-foreground hover:bg-secondary/80",
        ghost: "hover:bg-accent hover:text-accent-foreground",
        link: "text-primary underline-offset-4 hover:underline",
      },
      size: {
        default: "h-11 px-4 py-2 has-[>svg:first-child]:ps-3 has-[>svg:last-child]:pe-3 has-[>svg+[data-slot=button-spinner]]:pe-3",
        sm: "h-9 relative before:absolute before:inset-x-0 before:-inset-y-1 before:content-[''] rounded-md px-3 has-[>svg:first-child]:ps-2.5 has-[>svg:last-child]:pe-2.5 has-[>svg+[data-slot=button-spinner]]:pe-2.5",
        lg: "h-13 rounded-md px-6 [&_svg:not([class*='size-'])]:size-5 has-[>svg:first-child]:ps-4 has-[>svg:last-child]:pe-4 has-[>svg+[data-slot=button-spinner]]:pe-4",
        icon: "size-11",
      },
    },
    defaultVariants: {
      variant: "default",
      size: "default",
    },
  }
)

// Loading keeps the width: the content stays in the flow with its text transparent (still the button's name) and its
// icons hidden, and the spinner turns on top. The spinner goes last, so a leading icon is still the first child.
const loadingClasses =
  "relative [-webkit-text-fill-color:transparent] [&>svg]:invisible"

function Button({
  className,
  variant,
  size,
  asChild = false,
  loading = false,
  done = false,
  children,
  ...props
}: React.ComponentProps<"button"> &
  VariantProps<typeof buttonVariants> & {
    asChild?: boolean
    /**
     * Busy, as wide as at rest, with the spinner on top in full: `aria-disabled`, not `disabled`, so it keeps the focus,
     * and a click or Enter in a field sends nothing. Does not apply with asChild (Button.md).
     */
    loading?: boolean
    /** Just saved (the form's `recentlySuccessful`): a check in place of the text for a moment, as wide as at rest. */
    done?: boolean
  }) {
  if (asChild) {
    return (
      <Slot
        data-slot="button"
        className={cn(buttonVariants({ variant, size, className }))}
        {...props}
      >
        {children}
      </Slot>
    )
  }

  return (
    <button
      data-slot="button"
      className={cn(
        buttonVariants({ variant, size }),
        (loading || done) && loadingClasses,
        className
      )}
      {...props}
      aria-disabled={loading || props["aria-disabled"]}
      aria-busy={loading || undefined}
      onClick={(event) => {
        if (loading) {
          event.preventDefault()
          return
        }
        props.onClick?.(event)
      }}
    >
      {children}
      {loading && (
        <span data-slot="button-spinner" className="absolute inset-0 grid place-items-center">
          <Spinner />
        </span>
      )}
      {done && !loading && (
        <span data-slot="button-done" aria-hidden="true" className="absolute inset-0 grid place-items-center">
          <Check className="size-5 motion-safe:animate-in motion-safe:zoom-in-75 motion-safe:fade-in-0 duration-fast ease-out" />
        </span>
      )}
    </button>
  )
}

export { Button, buttonVariants }
