import type { SuperAdminOversightData } from '@/components/dashboard/super-admin-oversight';
import type { ViolatorsData } from '@/components/monitoring/kepatuhan-violators';

/** How many regu / orang the message names before "dan N lainnya" (a chat, not a report). */
const MAX_ROWS = 30;

/** "Selamat pagi/siang/sore/malam" by the reader's clock. */
function greeting(now: Date): string {
    const hour = now.getHours();

    if (hour < 11) {
        return 'Selamat pagi';
    }

    if (hour < 15) {
        return 'Selamat siang';
    }

    if (hour < 18) {
        return 'Selamat sore';
    }

    return 'Selamat malam';
}

/**
 * Kepatuhan & Pengawasan as a WhatsApp reminder (user, 2026-12-21): polite,
 * a good-natured reminder — never "patuh / tidak patuh", only what was not
 * input yet (logsheet, lembar mutasi, tugas terjadwal, jadwal bulanan) and by
 * whom (regu with its Leader Shift and members, or the person), with a thank
 * you — in WhatsApp's *bold* / _italic_ markup, ready to paste into a group.
 */
export function kepatuhanWhatsappText(
    oversight: SuperAdminOversightData & { violators?: ViolatorsData | null },
    unitLabel: string,
    pageUrl: string,
    now: Date = new Date(),
): string {
    const rows = oversight.violators?.rows ?? [];
    const lines: string[] = [
        '*PENGINGAT KELENGKAPAN INPUT*',
        `Unit: ${unitLabel}`,
        `Periode: ${oversight.window_label}`,
        '',
        `${greeting(now)} Bapak/Ibu rekan-rekan,`,
    ];

    if (rows.length === 0) {
        lines.push(
            'Seluruh input pada periode ini sudah lengkap. Terima kasih atas kerja keras dan kerja samanya 🙏',
            '',
            `Detail: ${pageUrl}`,
        );

        return lines.join('\n');
    }

    lines.push(
        'Dengan hormat, berikut kami sampaikan beberapa input yang belum diisi pada periode ini. Mohon bantuannya untuk dapat dilengkapi:',
        '',
    );

    rows.slice(0, MAX_ROWS).forEach((row, index) => {
        const who =
            row.kind === 'team' && !row.name
                ? `Regu bertugas (${row.role})`
                : [row.regu ? `Regu ${row.regu}` : null, row.name ?? row.role]
                      .filter(Boolean)
                      .join(' — ');

        lines.push(`${index + 1}. *${who}* — ${row.unit_name}`);

        if (row.name && row.kind !== 'team') {
            lines.push(`   _${row.role}_`);
        }

        if (row.members.length > 0) {
            lines.push(`   Anggota: ${row.members.join(', ')}`);
        }

        (
            [
                ['Logsheet belum diinput', row.counts.logsheet],
                [
                    'Lembar mutasi belum dibuat/diserahkan/diterima',
                    row.counts.mutasi,
                ],
                ['Tugas terjadwal belum diinput', row.counts.jadwal],
                ['Jadwal bulanan belum dibuat', row.counts.penjadwalan],
            ] as const
        )
            .filter(([, count]) => count > 0)
            .forEach(([label, count]) => lines.push(`   • ${label}: ${count}`));

        if (row.shifts.length > 0) {
            const order = ['pagi', 'sore', 'malam'];
            const rank = (label: string) => {
                const at = order.indexOf(label.split(' ')[0].toLowerCase());

                return at === -1 ? order.length : at;
            };
            const shifts = [...row.shifts]
                .map((shift) => shift.label)
                .sort((a, b) => rank(a) - rank(b));
            lines.push(`   Shift: ${shifts.join(', ')}`);
        }
    });

    if (rows.length > MAX_ROWS) {
        lines.push(
            `… dan ${rows.length - MAX_ROWS} lainnya, selengkapnya dapat dilihat di aplikasi.`,
        );
    }

    const total = (value: number | undefined) => value ?? 0;
    lines.push('', '*Ringkasan:*');

    if (oversight.logsheet_issues) {
        lines.push(
            `• Logsheet belum diinput: ${total(oversight.logsheet_issues.summary.total)}`,
        );
    }

    if (oversight.mutasi_issues) {
        lines.push(
            `• Lembar mutasi belum lengkap: ${total(oversight.mutasi_issues.summary.total)}`,
        );
    }

    lines.push(
        `• Tugas terjadwal belum diinput: ${total(oversight.missed_schedules.summary.total)}`,
        `• Jadwal bulanan belum dibuat: ${total(oversight.unscheduled_coordinators.summary.total_missing_schedules)}`,
        '',
        'Apabila sudah diinput atau ada kendala, mohon dapat diinformasikan. Terima kasih atas perhatian dan kerja samanya 🙏',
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
