import Initials from '@/components/humetria/initials';
import type { CareersPublicContent } from '@/types';

/** «Conozca al equipo y los lugares»: the photos the company uploaded, and what its people said, with their permission. */
export default function CareersTeam({
    photos,
    testimonials,
}: Pick<CareersPublicContent, 'photos' | 'testimonials'>) {
    return (
        <>
            {photos.length > 0 && (
                <div className="grid grid-cols-[repeat(auto-fit,minmax(260px,1fr))] gap-4">
                    {photos.map((photo) => (
                        <figure
                            key={photo.url}
                            className="m-0 flex flex-col gap-2"
                        >
                            <img
                                src={photo.url}
                                alt={photo.caption}
                                loading="lazy"
                                className="aspect-[4/3] w-full rounded-2xl object-cover"
                            />
                            <figcaption className="text-base text-muted-foreground">
                                {photo.caption}
                            </figcaption>
                        </figure>
                    ))}
                </div>
            )}
            {testimonials.map((testimonial) => (
                <figure
                    key={testimonial.name}
                    className="m-0 grid gap-5 rounded-[14px] border bg-card p-5 md:grid-cols-[auto_minmax(0,1fr)] md:p-7"
                >
                    <Initials name={testimonial.name} className="size-12" />
                    <div>
                        <blockquote className="text-lg leading-7 font-medium text-pretty md:text-xl md:leading-[1.875rem]">
                            «{testimonial.text}»
                        </blockquote>
                        <figcaption className="mt-3 text-base text-muted-foreground">
                            <b className="font-semibold text-foreground">
                                {testimonial.name}
                            </b>
                            {[testimonial.role, testimonial.tenure]
                                .filter((part) => part !== null && part !== '')
                                .map((part) => ` · ${part}`)}
                        </figcaption>
                    </div>
                </figure>
            ))}
        </>
    );
}
