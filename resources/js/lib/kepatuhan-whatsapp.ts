import type { SuperAdminOversightData } from '@/components/dashboard/super-admin-oversight';
import type { ViolatorsData } from '@/components/monitoring/kepatuhan-violators';

/** How many regu / orang the message names before "dan N lainnya" (a chat, not a report). */
const MAX_ROWS = 30;

/**
 * Kepatuhan & Pengawasan as a WhatsApp message (user, 2026-12-21): the
 * period, who did not comply (regu with its Leader Shift and members, or the
 * person) and what they missed, then the totals — in WhatsApp's *bold* /
 * _italic_ markup, ready to paste into a group.
 */
export function kepatuhanWhatsappText(
    oversight: SuperAdminOversightData & { violators?: ViolatorsData | null },
    unitLabel: string,
    pageUrl: string,
): string {
    const rows = oversight.violators?.rows ?? [];
    const lines: string[] = [
        '*MONITORING KEPATUHAN & PENGAWASAN*',
        `Unit: ${unitLabel}`,
        `Periode: ${oversight.window_label}`,
        '',
    ];

    if (rows.length === 0) {
        lines.push('✅ Semua sudah patuh pada periode ini.');
    } else {
        lines.push(`*Belum patuh (${rows.length}):*`);
        rows.slice(0, MAX_ROWS).forEach((row, index) => {
            const who = [
                row.regu ? `Regu ${row.regu}` : null,
                row.name ?? 'Belum ada nama',
            ]
                .filter(Boolean)
                .join(' — ');
            const counts = [
                ['Logsheet', row.counts.logsheet],
                ['Mutasi', row.counts.mutasi],
                ['Tugas', row.counts.jadwal],
                ['Buat jadwal', row.counts.penjadwalan],
            ]
                .filter(([, count]) => Number(count) > 0)
                .map(([label, count]) => `${label} ${count}`)
                .join(', ');

            lines.push(`${index + 1}. *${who}* (${row.unit_name})`);
            lines.push(`   _${row.role}_`);

            if (row.members.length > 0) {
                lines.push(`   Anggota: ${row.members.join(', ')}`);
            }

            lines.push(`   Temuan: ${counts} (total ${row.total})`);

            if (row.shifts.length > 0) {
                lines.push(
                    `   Shift: ${row.shifts.map((shift) => `${shift.label} ${shift.count}x`).join(', ')}`,
                );
            }
        });

        if (rows.length > MAX_ROWS) {
            lines.push(
                `… dan ${rows.length - MAX_ROWS} lainnya (lihat aplikasi).`,
            );
        }
    }

    const total = (value: number | undefined) => value ?? 0;
    lines.push('', '*Ringkasan temuan:*');

    if (oversight.logsheet_issues) {
        lines.push(
            `• Logsheet bermasalah: ${total(oversight.logsheet_issues.summary.total)}`,
        );
    }

    if (oversight.mutasi_issues) {
        lines.push(
            `• Lembar mutasi tertunda: ${total(oversight.mutasi_issues.summary.total)}`,
        );
    }

    lines.push(
        `• Tugas jadwal terlewat: ${total(oversight.missed_schedules.summary.total)}`,
        `• Jadwal belum dibuat koordinator: ${total(oversight.unscheduled_coordinators.summary.total_missing_schedules)}`,
        '',
        `Detail: ${pageUrl}`,
    );

    return lines.join('\n');
}

/** Copies text to the clipboard, falling back to a hidden textarea (http / older browsers). */
export async function copyText(text: string): Promise<boolean> {
    try {
        if (navigator.clipboard && window.isSecureContext) {
            await navigator.clipboard.writeText(text);

            return true;
        }
    } catch {
        // fall through to the textarea copy
    }

    const area = document.createElement('textarea');
    area.value = text;
    area.setAttribute('readonly', '');
    area.style.position = 'fixed';
    area.style.opacity = '0';
    document.body.appendChild(area);
    area.select();
    const copied = document.execCommand('copy');
    document.body.removeChild(area);

    return copied;
}
