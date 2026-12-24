import { Badge } from '@/components/ui/badge';
import { cn } from '@/lib/utils';
import type { Tone } from '@/types';

const variantByTone = {
    neutral: 'status-draft',
    info: 'status-in-progress',
    success: 'status-completed',
    warning: 'status-pending',
    danger: 'status-rejected',
} as const;

/**
 * Renders a status with a soft background and dark text, per the design system.
 * The label carries the meaning so the state never depends on colour alone.
 *
 * `wrap`: for a label that is a whole sentence (the status of a report). On a
 * phone it breaks into lines instead of pushing the page wider than the screen.
 */
export function StatusBadge({
    tone = 'neutral',
    wrap = false,
    children,
}: {
    tone?: Tone;
    wrap?: boolean;
    children: React.ReactNode;
}) {
    return (
        <Badge
            variant={variantByTone[tone]}
            className={cn(
                wrap &&
                    'max-md:max-w-full max-md:shrink max-md:whitespace-normal',
            )}
        >
            {children}
        </Badge>
    );
}
