import { LazyMotion, MotionConfig } from 'motion/react';
import type { ReactNode } from 'react';
import { cspNonce } from '@/lib/csp-nonce';

// A function, so LazyMotion fetches the features once the page is painted and not in the bundle that paints it.
const features = () =>
    import('@/lib/motion-features').then((module) => module.default);

/**
 * The one provider of Motion, around every page (app.tsx): its features load deferred, it honors reduced motion (transforms
 * and layout off, fades kept) and passes the CSP nonce to the styles Motion injects. Until the features arrive an `m`
 * element renders still, in its final place.
 */
export default function MotionProvider({ children }: { children: ReactNode }) {
    return (
        <LazyMotion features={features} strict>
            <MotionConfig
                reducedMotion="user"
                {...(cspNonce === undefined ? {} : { nonce: cspNonce })}
            >
                {children}
            </MotionConfig>
        </LazyMotion>
    );
}
