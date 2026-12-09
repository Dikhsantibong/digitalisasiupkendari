import { useFlashToast } from '@/hooks/use-flash-toast';
import { useAppearance } from '@/hooks/use-appearance';
import { useIsMobile } from '@/hooks/use-mobile';
import { Toaster as Sonner, type ToasterProps } from 'sonner';

function Toaster({ ...props }: ToasterProps) {
    const { appearance } = useAppearance();
    // Phones: toasts at the top, under the page bar, so they never cover the Tambah / Simpan bar at the bottom.
    const isMobile = useIsMobile();

    useFlashToast();

    return (
        <Sonner
            theme={appearance}
            className="toaster group"
            position={isMobile ? 'top-center' : 'bottom-right'}
            mobileOffset={{ top: 64 }}
            // Phones (user, 2026-12-09): the toast covers the page's filters, so it has a close
            // button, can be swiped up and leaves after 2.5 s. Desktop keeps sonner's defaults.
            closeButton={isMobile}
            duration={isMobile ? 2500 : undefined}
            swipeDirections={isMobile ? ['top', 'left', 'right'] : undefined}
            toastOptions={
                isMobile
                    ? { classNames: { closeButton: '!size-6 [&>svg]:!size-3.5' } }
                    : undefined
            }
            style={
                {
                    '--normal-bg': 'var(--popover)',
                    '--normal-text': 'var(--popover-foreground)',
                    '--normal-border': 'var(--border)',
                } as React.CSSProperties
            }
            {...props}
        />
    );
}

export { Toaster };
