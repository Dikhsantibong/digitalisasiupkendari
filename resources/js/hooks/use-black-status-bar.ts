import { useEffect } from 'react';

/** The phone's status bar turns black with a black full screen (photo, camera). */
export function useBlackStatusBar(open: boolean) {
    useEffect(() => {
        const theme = document.querySelector<HTMLMetaElement>(
            'meta[name="theme-color"]',
        );
        const before = theme?.content;

        if (!open || !theme || before === undefined) {
            return;
        }

        theme.content = '#000000';

        return () => {
            theme.content = before;
        };
    }, [open]);
}
