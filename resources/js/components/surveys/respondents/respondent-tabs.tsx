import CountTabs from '@/components/humetria/count-tabs';

/** Who answered and, by roster, who was invited and has not: each a view of the list in its address. */
export default function RespondentTabs({
    url,
    tabs,
    show,
}: {
    url: string;
    tabs: { answered: number; pending: number | null };
    show: 'answered' | 'pending';
}) {
    return (
        <CountTabs
            label="Estado de las personas"
            tabs={[
                {
                    label: 'Contestaron',
                    count: tabs.answered,
                    href: url,
                    active: show === 'answered',
                },
                ...(tabs.pending === null
                    ? []
                    : [
                          {
                              label: 'No contestaron',
                              count: tabs.pending,
                              href: `${url}?show=pending`,
                              active: show === 'pending',
                          },
                      ]),
            ]}
        />
    );
}
