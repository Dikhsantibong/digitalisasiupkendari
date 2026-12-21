import type { SuperAdminOversightData } from '@/components/dashboard/super-admin-oversight';
import type {
    ViolationCategory,
    ViolatorsData,
} from '@/components/monitoring/kepatuhan-violators';

/** How many regu / orang the message names before "dan N lainnya" (a chat, not a report). */
const MAX_ROWS = 30;

/** Findings listed per category of one regu / orang before "dan N lainnya". */
const MAX_FINDINGS = 15;

/** The order and wording of the finding groups. */
const CATEGORY_TITLES: [ViolationCategory, string][] = [
    ['logsheet', 'Logsheet belum diinput'],
    ['mutasi', 'Lembar mutasi belum lengkap'],
    ['jadwal', 'Tugas terjadwal belum diinput'],
    ['penjadwalan', 'Jadwal bulanan belum dibuat'],
];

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

        const findings = row.findings ?? row.details;

        CATEGORY_TITLES.forEach(([category, title]) => {
            const items = findings.filter(
                (finding) => finding.category === category,
            );
            const count = row.counts[category];

            if (count === 0) {
                return;
            }

            lines.push(`   _${title} (${count}):_`);
            items
                .slice(0, MAX_FINDINGS)
                .forEach((finding) => lines.push(`   - ${finding.text}`));

            if (items.length > MAX_FINDINGS) {
                lines.push(
                    `   - … dan ${items.length - MAX_FINDINGS} lainnya (lihat aplikasi)`,
                );
            }
        });

        lines.push('');
    });

    if (rows.length > MAX_ROWS) {
        lines.push(
            `… dan ${rows.length - MAX_ROWS} lainnya, selengkapnya dapat dilihat di aplikasi.`,
        );
    }

    const total = (value: number | undefined) => value ?? 0;

    if (lines[lines.length - 1] !== '') {
        lines.push('');
    }

    lines.push('*Ringkasan:*');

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
