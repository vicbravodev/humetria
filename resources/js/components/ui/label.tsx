import * as LabelPrimitive from "@radix-ui/react-label"
import * as React from "react"

import { cn } from "@/lib/utils"

// «(opcional)» beside the name of a field that may stay empty, in muted text (Field.md). The space goes inside, so the
// label still reads «Nota (opcional)». A legend or a title that names a field takes it as is.
function OptionalMark() {
  return (
    <span className="font-normal text-muted-foreground">
      {' '}
      (opcional)
    </span>
  )
}

function Label({
  className,
  optional = false,
  children,
  ...props
}: React.ComponentProps<typeof LabelPrimitive.Root> & {
  /** Marks the field «(opcional)», in muted text. */
  optional?: boolean
}) {
  return (
    <LabelPrimitive.Root
      data-slot="label"
      className={cn(
        "text-sm leading-none font-medium select-none group-data-[disabled=true]:pointer-events-none group-data-[disabled=true]:opacity-50 peer-disabled:cursor-not-allowed peer-disabled:opacity-50",
        className
      )}
      {...props}
    >
      {children}
      {optional && <OptionalMark />}
    </LabelPrimitive.Root>
  )
}

export { Label, OptionalMark }
