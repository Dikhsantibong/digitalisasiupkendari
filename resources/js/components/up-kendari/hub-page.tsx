import { Head, Link } from '@inertiajs/react';
import type { InertiaLinkProps } from '@inertiajs/react';
import type { LucideIcon } from 'lucide-react';
import { PageHeader } from '@/components/page-header';
import { Button } from '@/components/ui/button';

export type HubItem = {
    key: string;
    title: string;
    description: string;
    icon: LucideIcon;
    href: NonNullable<InertiaLinkProps['href']>;
};

/** The menu page of a UP Kendari section, with the cards of the other Jadwal & Formulir hubs. */
export function UpKendariHubPage({
    title,
    description,
    items,
}: {
    title: string;
    description: string;
    items: HubItem[];
}) {
    return (
        <>
            <Head title={title} />
            <div className="flex flex-1 flex-col gap-4 p-4 md:p-6">
                <PageHeader title={title} description={description} />

                <div className="grid gap-4 md:grid-cols-2 lg:grid-cols-3">
                    {items.map((item) => {
                        const Icon = item.icon;

                        return (
                            <div
                                key={item.key}
                                className="flex flex-col justify-between gap-4 rounded-md border border-border bg-card p-5 transition-all hover:border-primary/50"
                            >
                                <div>
                                    <div className="mb-3 flex size-10 items-center justify-center rounded-lg bg-primary/10 text-primary">
                                        <Icon className="size-5" />
                                    </div>
                                    <h2 className="text-base font-semibold text-foreground">
                                        {item.title}
                                    </h2>
                                    <p className="mt-1 text-[13px] text-muted-foreground">
                                        {item.description}
                                    </p>
                                </div>
                                <div className="pt-2">
                                    <Button
                                        asChild
                                        className="w-full justify-center gap-2"
                                    >
                                        <Link
                                            href={item.href}
                                            aria-label={`Buka ${item.title}`}
                                        >
                                            <Icon className="size-4" />
                                            Buka
                                        </Link>
                                    </Button>
                                </div>
                            </div>
                        );
                    })}
                </div>
            </div>
        </>
    );
}
