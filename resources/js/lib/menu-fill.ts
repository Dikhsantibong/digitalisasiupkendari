import { Eye, PencilLine, RefreshCw } from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import type { Tone } from '@/types';

/**
 * How the figures get on an input page (user, 2026-12-30), told by what the
 * person has to do there:
 * - `isi`: something on the page can only be typed there, every period;
 * - `otomatis`: the page is complete without typing; a figure can be corrected;
 * - `lihat`: nothing to type, the page only shows the result.
 */
export type MenuFillKind = 'isi' | 'otomatis' | 'lihat';

export type MenuFill =
    | {
          kind: 'isi';
          /** What is typed. */
          isi: string;
          /** The part that needs no typing: "dari Opname BBM operator". */
          otomatis?: string;
          /** The Input Laporan Project page the "Tarik dari Input Project" button copies. */
          tarik?: string;
      }
    | {
          kind: 'otomatis';
          otomatis: string;
          /** What no other page holds, typed only when there is any. */
          isi?: string;
      }
    | { kind: 'lihat'; otomatis: string };

export const MENU_FILL_KINDS: Record<
    MenuFillKind,
    { label: string; short: string; icon: LucideIcon; tone: Tone }
> = {
    isi: {
        label: 'Harus diisi',
        short: 'Harus diisi',
        icon: PencilLine,
        tone: 'warning',
    },
    otomatis: {
        label: 'Otomatis, bisa dikoreksi',
        short: 'Otomatis',
        icon: RefreshCw,
        tone: 'info',
    },
    lihat: {
        label: 'Hanya dilihat',
        short: 'Hanya dilihat',
        icon: Eye,
        tone: 'neutral',
    },
};

/** The explanation of a mark, line by line: what is typed, what comes by itself. */
export function menuFillLines(
    fill: MenuFill,
): { label: string; text: string }[] {
    const lines =
        fill.kind === 'isi'
            ? [
                  { label: 'Diisi', text: fill.isi },
                  { label: 'Otomatis', text: fill.otomatis },
                  { label: 'Bisa ditarik', text: fill.tarik },
              ]
            : [
                  { label: 'Otomatis', text: fill.otomatis },
                  {
                      label: 'Lengkapi bila ada',
                      text: fill.kind === 'otomatis' ? fill.isi : undefined,
                  },
              ];

    return lines.filter(
        (line): line is { label: string; text: string } =>
            line.text !== undefined,
    );
}
