import { Head, Link, router } from '@inertiajs/react';
import {
    ArrowDown,
    ArrowUp,
    CheckSquare,
    Cpu,
    Plus,
    Save,
    Trash2,
} from 'lucide-react';
import { useMemo, useState } from 'react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { cn } from '@/lib/utils';
import { dashboard } from '@/routes';
import harPatrolCheckTemplate from '@/routes/har/patrol-check-template';
import operasiPatrolCheckTemplate from '@/routes/operasi/patrol-check-template';

type RawItem = {
    key: string;
    system: string;
    peralatan: string;
};

type EditableItem = RawItem & { uid: string };

type Template = {
    id: number;
    code: string;
    name: string;
    description: string | null;
    item_label: string | null;
    is_default: boolean;
    items: RawItem[];
};

type MachineOption = {
    id: number;
    name: string;
    unit: string | null;
    template_id: number | null;
};

type Props = {
    templates: Template[];
    machines: MachineOption[];
    can_manage: boolean;
    can_view_operasi?: boolean;
};

type Tab = 'items' | 'mesin';

let seq = 0;
const nextUid = () => `hpc-${++seq}`;

/**
 * Template Patrol Check PEMELIHARAAN (Master Data): the items of the Laporan
 * Patrol Check Pemeliharaan per machine — separate from the Operasi Patrol
 * Check Mesin templates.
 */
export default function HarPatrolCheckTemplateIndex({
    templates,
    machines,
    can_manage,
    can_view_operasi = false,
}: Props) {
    const selectedFromQuery =
        typeof window !== 'undefined'
            ? Number(
                  new URLSearchParams(window.location.search).get('template'),
              )
            : 0;
    const initial =
        templates.find((t) => t.id === selectedFromQuery) ?? templates[0];
    const [selectedId, setSelectedId] = useState<number>(initial?.id ?? 0);
    const current =
        templates.find((t) => t.id === selectedId) ?? templates[0] ?? null;

    const [creating, setCreating] = useState(false);
    const [newName, setNewName] = useState('');
    const [copyFrom, setCopyFrom] = useState<string>(
        String(templates[0]?.id ?? 'none'),
    );
    const [busyCreate, setBusyCreate] = useState(false);

    const submitCreate = () => {
        if (!newName.trim()) {
            return;
        }

        setBusyCreate(true);
        router.post(
            harPatrolCheckTemplate.store().url,
            {
                name: newName.trim(),
                copy_from: copyFrom === 'none' ? null : Number(copyFrom),
            },
            {
                onSuccess: () => {
                    const id = Number(
                        new URLSearchParams(window.location.search).get(
                            'template',
                        ),
                    );

                    if (id) {
                        setSelectedId(id);
                    }

                    setCreating(false);
                    setNewName('');
                },
                onFinish: () => setBusyCreate(false),
            },
        );
    };

    const machineCount = (id: number) =>
        machines.filter((m) => m.template_id === id).length;

    return (
        <>
            <Head title="Template Patrol Check Pemeliharaan" />
            <div className="flex flex-col gap-4 p-4 sm:p-6">
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <h1 className="text-xl font-bold tracking-tight">
                            Template Patrol Check Pemeliharaan
                        </h1>
                        <p className="text-[13px] text-muted-foreground">
                            Daftar uraian pemeriksaan Laporan Patrol Check
                            Pemeliharaan (N / T per tanggal) untuk tiap mesin.
                            Mesin tanpa template memakai template bawaan.
                        </p>
                    </div>
                    {can_view_operasi && (
                        <div className="inline-flex rounded-md border border-border p-0.5 text-[12.5px]">
                            <Link
                                href={operasiPatrolCheckTemplate.index().url}
                                className="rounded px-3 py-1.5 text-muted-foreground hover:bg-muted"
                            >
                                Operasi
                            </Link>
                            <span className="rounded bg-primary px-3 py-1.5 font-medium text-primary-foreground">
                                Pemeliharaan
                            </span>
                        </div>
                    )}
                </div>

                <div className="grid gap-4 lg:grid-cols-[270px_minmax(0,1fr)]">
                    <aside className="flex flex-col gap-2">
                        {templates.map((t) => {
                            const active = current?.id === t.id;

                            return (
                                <button
                                    key={t.id}
                                    type="button"
                                    onClick={() => setSelectedId(t.id)}
                                    className={cn(
                                        'flex flex-col gap-1.5 rounded-lg border p-3 text-left transition',
                                        active
                                            ? 'border-primary bg-primary/5 ring-1 ring-primary'
                                            : 'border-border bg-card hover:bg-muted/40',
                                    )}
                                >
                                    <div className="flex items-start justify-between gap-2">
                                        <span className="text-[13.5px] font-semibold">
                                            {t.name}
                                        </span>
                                        {t.is_default && (
                                            <Badge variant="secondary">
                                                Bawaan
                                            </Badge>
                                        )}
                                    </div>
                                    <span className="text-[11.5px] text-muted-foreground">
                                        {t.items.length} item ·{' '}
                                        {t.is_default
                                            ? 'mesin lainnya'
                                            : `${machineCount(t.id)} mesin`}
                                    </span>
                                </button>
                            );
                        })}

                        {can_manage && (
                            <Button
                                variant="outline"
                                onClick={() => setCreating(true)}
                                className="justify-start gap-2"
                            >
                                <Plus className="size-4" />
                                Template Baru
                            </Button>
                        )}
                    </aside>

                    {current && (
                        <TemplateEditor
                            key={current.id}
                            template={current}
                            templates={templates}
                            machines={machines}
                            canManage={can_manage}
                            onDeleted={() =>
                                setSelectedId(templates[0]?.id ?? 0)
                            }
                        />
                    )}
                </div>
            </div>

            <Dialog open={creating} onOpenChange={setCreating}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>
                            Tambah Template Patrol Check Pemeliharaan
                        </DialogTitle>
                        <DialogDescription>
                            Buat template kosong atau salin daftar uraian dari
                            template yang sudah ada.
                        </DialogDescription>
                    </DialogHeader>
                    <div className="flex flex-col gap-3">
                        <label className="flex flex-col gap-1 text-[13px] font-medium">
                            Nama Template
                            <Input
                                value={newName}
                                onChange={(e) => setNewName(e.target.value)}
                                placeholder="mis. PLTD Kolaka (SWD)"
                                autoFocus
                            />
                        </label>
                        <label className="flex flex-col gap-1 text-[13px] font-medium">
                            Salin Dari
                            <Select
                                value={copyFrom}
                                onValueChange={setCopyFrom}
                            >
                                <SelectTrigger>
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="none">
                                        Kosong (mulai dari awal)
                                    </SelectItem>
                                    {templates.map((t) => (
                                        <SelectItem
                                            key={t.id}
                                            value={String(t.id)}
                                        >
                                            {t.name}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        </label>
                    </div>
                    <DialogFooter>
                        <Button
                            variant="outline"
                            onClick={() => setCreating(false)}
                        >
                            Batal
                        </Button>
                        <Button
                            onClick={submitCreate}
                            disabled={busyCreate || !newName.trim()}
                        >
                            {busyCreate ? 'Membuat…' : 'Buat Template'}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </>
    );
}

function TemplateEditor({
    template,
    templates,
    machines,
    canManage,
    onDeleted,
}: {
    template: Template;
    templates: Template[];
    machines: MachineOption[];
    canManage: boolean;
    onDeleted: () => void;
}) {
    const [tab, setTab] = useState<Tab>('items');
    const [name, setName] = useState(template.name);
    const [description, setDescription] = useState(template.description ?? '');
    const [itemLabel, setItemLabel] = useState(template.item_label ?? '');
    const [items, setItems] = useState<EditableItem[]>(() =>
        template.items.map((item) => ({ ...item, uid: nextUid() })),
    );
    const [machineIds, setMachineIds] = useState<number[]>(() =>
        machines.filter((m) => m.template_id === template.id).map((m) => m.id),
    );
    const [saving, setSaving] = useState(false);
    const [confirmDelete, setConfirmDelete] = useState(false);
    const [errors, setErrors] = useState<Record<string, string>>({});
    const readOnly = !canManage;

    const machinesByUnit = useMemo(() => {
        const groups = new Map<string, MachineOption[]>();

        for (const m of machines) {
            const label = m.unit ?? 'Tanpa Unit';
            const list = groups.get(label) ?? [];
            list.push(m);
            groups.set(label, list);
        }

        return Array.from(groups.entries());
    }, [machines]);

    const otherTemplateName = (id: number | null) =>
        id === null || id === template.id
            ? null
            : templates.find((t) => t.id === id)?.name;

    const save = () => {
        setSaving(true);
        setErrors({});
        router.put(
            harPatrolCheckTemplate.update(template.id).url,
            {
                name,
                description: description || null,
                item_label: itemLabel || null,
                items: items.map(({ key, system, peralatan }) => ({
                    key,
                    system,
                    peralatan,
                })),
                machine_ids: machineIds,
            },
            {
                preserveScroll: true,
                onError: (e) => setErrors(e as Record<string, string>),
                onFinish: () => setSaving(false),
            },
        );
    };

    const destroy = () => {
        router.delete(harPatrolCheckTemplate.destroy(template.id).url, {
            preserveScroll: true,
            onSuccess: () => {
                setConfirmDelete(false);
                onDeleted();
            },
        });
    };

    const moveItem = (index: number, delta: number) => {
        const target = index + delta;

        if (target < 0 || target >= items.length) {
            return;
        }

        setItems((prev) => {
            const next = [...prev];
            [next[index], next[target]] = [next[target], next[index]];

            return next;
        });
    };

    const updateItem = (uid: string, patch: Partial<EditableItem>) => {
        setItems((prev) =>
            prev.map((it) => (it.uid === uid ? { ...it, ...patch } : it)),
        );
    };

    const addItem = () => {
        const last = items[items.length - 1];
        setItems((prev) => [
            ...prev,
            {
                uid: nextUid(),
                key: last?.key ?? '',
                system: last?.system ?? 'PEMERIKSAAN HARIAN MESIN',
                peralatan: '',
            },
        ]);
    };

    return (
        <section className="flex min-w-0 flex-col gap-4 rounded-lg border border-border bg-card p-4">
            <div className="flex flex-wrap items-end justify-between gap-3">
                <div className="grid flex-1 gap-3 sm:grid-cols-[220px_1fr_180px]">
                    <label className="flex flex-col gap-1 text-[12px] font-medium text-muted-foreground">
                        Nama Template
                        <Input
                            value={name}
                            onChange={(e) => setName(e.target.value)}
                            disabled={readOnly}
                        />
                    </label>
                    <label className="flex flex-col gap-1 text-[12px] font-medium text-muted-foreground">
                        Keterangan
                        <Input
                            value={description}
                            onChange={(e) => setDescription(e.target.value)}
                            disabled={readOnly}
                            placeholder="Unit atau jenis mesin pemakai"
                        />
                    </label>
                    <label className="flex flex-col gap-1 text-[12px] font-medium text-muted-foreground">
                        Judul Kolom Item
                        <Input
                            value={itemLabel}
                            onChange={(e) => setItemLabel(e.target.value)}
                            disabled={readOnly}
                            placeholder="PERALATAN"
                        />
                    </label>
                </div>

                {canManage && (
                    <div className="flex items-center gap-2">
                        {!template.is_default && (
                            <Button
                                variant="outline"
                                size="sm"
                                className="gap-1.5 border-destructive/40 text-destructive hover:bg-destructive/10"
                                onClick={() => setConfirmDelete(true)}
                            >
                                <Trash2 className="size-4" />
                                Hapus
                            </Button>
                        )}
                        <Button
                            size="sm"
                            onClick={save}
                            disabled={saving || !name.trim()}
                            className="gap-1.5"
                        >
                            <Save className="size-4" />
                            {saving ? 'Menyimpan…' : 'Simpan Template'}
                        </Button>
                    </div>
                )}
            </div>

            {Object.keys(errors).length > 0 && (
                <div className="rounded-md border border-destructive/40 bg-destructive/10 p-2.5 text-[12.5px] text-destructive">
                    {Object.values(errors).map((err, i) => (
                        <p key={i}>{err}</p>
                    ))}
                </div>
            )}

            <div className="flex flex-wrap gap-1 border-b border-border pb-2">
                {(
                    [
                        [
                            'items',
                            `Uraian Pemeriksaan (${items.length})`,
                            CheckSquare,
                        ],
                        [
                            'mesin',
                            `Mesin Pemakai (${template.is_default ? 'Bawaan' : machineIds.length})`,
                            Cpu,
                        ],
                    ] as const
                ).map(([key, label, Icon]) => (
                    <Button
                        key={key}
                        size="sm"
                        variant={tab === key ? 'default' : 'ghost'}
                        className="gap-1.5"
                        onClick={() => setTab(key)}
                    >
                        <Icon className="size-4" />
                        {label}
                    </Button>
                ))}
            </div>

            {tab === 'items' && (
                <div className="flex flex-col gap-3">
                    <p className="text-[12.5px] text-muted-foreground">
                        Baris dengan Sistem / Kelompok yang sama tampil dalam
                        satu kelompok di lembar. Bulan yang sudah diisi tetap
                        memakai format saat diisi.
                    </p>

                    <div className="overflow-x-auto rounded-md border border-border">
                        <table className="w-full border-collapse text-[12.5px]">
                            <thead className="bg-muted/60 text-left text-[11.5px] text-muted-foreground uppercase">
                                <tr>
                                    <th className="w-10 px-2 py-2 text-center">
                                        No
                                    </th>
                                    <th className="w-52 px-2 py-2">
                                        Sistem / Kelompok
                                    </th>
                                    <th className="min-w-64 px-2 py-2">
                                        {itemLabel || 'Peralatan'}
                                    </th>
                                    {canManage && (
                                        <th className="w-24 border-l border-border px-2 py-2 text-center">
                                            Aksi
                                        </th>
                                    )}
                                </tr>
                            </thead>
                            <tbody>
                                {items.map((item, idx) => (
                                    <tr
                                        key={item.uid}
                                        className="border-t border-border"
                                    >
                                        <td className="px-2 text-center text-muted-foreground tabular-nums">
                                            {idx + 1}
                                        </td>
                                        <td className="border-l border-border p-1">
                                            <Input
                                                value={item.system}
                                                disabled={readOnly}
                                                onChange={(e) =>
                                                    updateItem(item.uid, {
                                                        system: e.target.value,
                                                    })
                                                }
                                                className="h-8 border-0 bg-transparent px-1.5 text-[12.5px] shadow-none focus-visible:ring-1"
                                            />
                                        </td>
                                        <td className="border-l border-border p-1">
                                            <Input
                                                value={item.peralatan}
                                                disabled={readOnly}
                                                onChange={(e) =>
                                                    updateItem(item.uid, {
                                                        peralatan:
                                                            e.target.value,
                                                    })
                                                }
                                                className="h-8 border-0 bg-transparent px-1.5 text-[12.5px] shadow-none focus-visible:ring-1"
                                            />
                                        </td>
                                        {canManage && (
                                            <td className="border-l border-border px-1 text-center">
                                                <div className="inline-flex items-center gap-0.5">
                                                    <Button
                                                        type="button"
                                                        size="icon"
                                                        variant="ghost"
                                                        className="size-7"
                                                        disabled={idx === 0}
                                                        onClick={() =>
                                                            moveItem(idx, -1)
                                                        }
                                                        aria-label="Naik"
                                                    >
                                                        <ArrowUp className="size-3.5" />
                                                    </Button>
                                                    <Button
                                                        type="button"
                                                        size="icon"
                                                        variant="ghost"
                                                        className="size-7"
                                                        disabled={
                                                            idx ===
                                                            items.length - 1
                                                        }
                                                        onClick={() =>
                                                            moveItem(idx, 1)
                                                        }
                                                        aria-label="Turun"
                                                    >
                                                        <ArrowDown className="size-3.5" />
                                                    </Button>
                                                    <Button
                                                        type="button"
                                                        size="icon"
                                                        variant="ghost"
                                                        className="size-7 text-destructive"
                                                        onClick={() =>
                                                            setItems((prev) =>
                                                                prev.filter(
                                                                    (x) =>
                                                                        x.uid !==
                                                                        item.uid,
                                                                ),
                                                            )
                                                        }
                                                        aria-label="Hapus"
                                                    >
                                                        <Trash2 className="size-3.5" />
                                                    </Button>
                                                </div>
                                            </td>
                                        )}
                                    </tr>
                                ))}
                                {items.length === 0 && (
                                    <tr>
                                        <td
                                            colSpan={canManage ? 4 : 3}
                                            className="px-3 py-6 text-center text-muted-foreground"
                                        >
                                            Belum ada uraian. Klik "+ Tambah
                                            Baris" untuk menambahkan.
                                        </td>
                                    </tr>
                                )}
                            </tbody>
                        </table>
                    </div>

                    {canManage && (
                        <div>
                            <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                className="gap-1.5"
                                onClick={addItem}
                            >
                                <Plus className="size-4" />
                                Tambah Baris
                            </Button>
                        </div>
                    )}
                </div>
            )}

            {tab === 'mesin' && (
                <div className="flex flex-col gap-3">
                    {template.is_default ? (
                        <p className="rounded-md border border-border bg-muted/30 p-3 text-[13px] text-muted-foreground">
                            Template <strong>{template.name}</strong> adalah
                            template bawaan — seluruh mesin yang belum dipilih
                            di template lain otomatis memakai format ini.
                        </p>
                    ) : (
                        <>
                            <p className="text-[12.5px] text-muted-foreground">
                                Centang mesin yang memakai template{' '}
                                <strong>{template.name}</strong>.
                            </p>
                            <div className="grid gap-3 md:grid-cols-2">
                                {machinesByUnit.map(([unitName, list]) => {
                                    const unitIds = list.map((m) => m.id);
                                    const allSelected = unitIds.every((id) =>
                                        machineIds.includes(id),
                                    );

                                    return (
                                        <div
                                            key={unitName}
                                            className="flex flex-col gap-2 rounded-md border border-border p-3"
                                        >
                                            <label className="flex items-center gap-2 border-b border-border pb-1.5 text-[13px] font-semibold">
                                                <Checkbox
                                                    checked={allSelected}
                                                    disabled={readOnly}
                                                    onCheckedChange={(v) =>
                                                        setMachineIds((prev) =>
                                                            v === true
                                                                ? Array.from(
                                                                      new Set([
                                                                          ...prev,
                                                                          ...unitIds,
                                                                      ]),
                                                                  )
                                                                : prev.filter(
                                                                      (id) =>
                                                                          !unitIds.includes(
                                                                              id,
                                                                          ),
                                                                  ),
                                                        )
                                                    }
                                                />
                                                {unitName}
                                            </label>
                                            <div className="flex flex-col gap-1.5">
                                                {list.map((m) => {
                                                    const other =
                                                        otherTemplateName(
                                                            m.template_id,
                                                        );

                                                    return (
                                                        <label
                                                            key={m.id}
                                                            className="flex items-center justify-between gap-2 text-[12.5px]"
                                                        >
                                                            <span className="flex items-center gap-2">
                                                                <Checkbox
                                                                    checked={machineIds.includes(
                                                                        m.id,
                                                                    )}
                                                                    disabled={
                                                                        readOnly
                                                                    }
                                                                    onCheckedChange={(
                                                                        v,
                                                                    ) =>
                                                                        setMachineIds(
                                                                            (
                                                                                prev,
                                                                            ) =>
                                                                                v ===
                                                                                true
                                                                                    ? [
                                                                                          ...prev,
                                                                                          m.id,
                                                                                      ]
                                                                                    : prev.filter(
                                                                                          (
                                                                                              id,
                                                                                          ) =>
                                                                                              id !==
                                                                                              m.id,
                                                                                      ),
                                                                        )
                                                                    }
                                                                />
                                                                {m.name}
                                                            </span>
                                                            {other && (
                                                                <span className="text-[11px] text-amber-600">
                                                                    ({other})
                                                                </span>
                                                            )}
                                                        </label>
                                                    );
                                                })}
                                            </div>
                                        </div>
                                    );
                                })}
                            </div>
                        </>
                    )}
                </div>
            )}

            <Dialog open={confirmDelete} onOpenChange={setConfirmDelete}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>Hapus Template?</DialogTitle>
                        <DialogDescription>
                            Template <strong>{template.name}</strong> akan
                            dihapus. Mesin yang memakainya kembali ke template
                            bawaan; data patrol check yang sudah tersimpan tetap
                            aman.
                        </DialogDescription>
                    </DialogHeader>
                    <DialogFooter>
                        <Button
                            variant="outline"
                            onClick={() => setConfirmDelete(false)}
                        >
                            Batal
                        </Button>
                        <Button variant="destructive" onClick={destroy}>
                            Hapus Template
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </section>
    );
}

HarPatrolCheckTemplateIndex.layout = {
    breadcrumbs: [
        { title: 'Dashboard', href: dashboard() },
        {
            title: 'Template Patrol Check Pemeliharaan',
            href: harPatrolCheckTemplate.index(),
        },
    ],
};
