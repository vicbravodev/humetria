import type { ReactNode } from 'react';
import Notice from '@/components/humetria/notice';

/**
 * Above the cases (boards V4-Quejas-Bandeja and V4-Quejas-Caso): who may see them, and that opening one leaves a record. The
 * page of a case adds at the right that this reading is already in the log.
 */
export default function ConfidentialBanner({
    children,
    note,
}: {
    children: ReactNode;
    note?: string;
}) {
    return (
        <Notice
            tone="confidential"
            {...(note === undefined
                ? {}
                : {
                      action: (
                          <p className="text-caption text-muted-foreground">
                              {note}
                          </p>
                      ),
                  })}
        >
            <p>{children}</p>
        </Notice>
    );
}
