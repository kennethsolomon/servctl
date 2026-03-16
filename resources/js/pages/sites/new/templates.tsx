import { Head, router, useForm } from '@inertiajs/react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import AppLayout from '@/layouts/app-layout';
import * as sitesRoutes from '@/routes/projects/sites';
import * as templatesRoutes from '@/routes/projects/templates';

interface Template {
    slug: string;
    name: string;
    description: string;
    version: string;
    siteType: string;
    requirements: string[];
    icon: string;
    sourceType: string;
    sourceUrl: string | null;
}

interface Server {
    id: number;
    name: string;
    ip: string;
}

interface Project {
    id: number;
    name: string;
}

interface Props {
    project: Project;
    servers: Server[];
    templates: Template[];
}

export default function TemplatesPage({ project, servers, templates }: Props) {
    const [selectedSlug, setSelectedSlug] = useState<string | null>(null);
    const { data, setData, post, processing } = useForm({
        server_id: '',
        template_slug: '',
        domain: '',
    });

    function selectTemplate(slug: string) {
        setSelectedSlug(slug);
        setData('template_slug', slug);
    }

    function handleScan(e: React.FormEvent) {
        e.preventDefault();
        post(templatesRoutes.scan.url(project.id));
    }

    return (
        <AppLayout>
            <Head title="Choose a Template" />
            <div className="mx-auto max-w-5xl space-y-6 p-6">
                <div>
                    <h1 className="text-3xl font-bold tracking-tight">
                        App Templates
                    </h1>
                    <p className="mt-1 text-sm text-muted-foreground">
                        Choose a template to get started quickly.
                    </p>
                </div>

                <form onSubmit={handleScan} className="space-y-4">
                    <div className="grid gap-4 sm:grid-cols-2">
                        <div className="space-y-2">
                            <Label>Server</Label>
                            <Select
                                value={data.server_id}
                                onValueChange={(v) => setData('server_id', v)}
                            >
                                <SelectTrigger>
                                    <SelectValue placeholder="Select a server" />
                                </SelectTrigger>
                                <SelectContent>
                                    {servers.map((s) => (
                                        <SelectItem
                                            key={s.id}
                                            value={String(s.id)}
                                        >
                                            {s.name} ({s.ip})
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        </div>
                        <div className="space-y-2">
                            <Label>Domain (optional)</Label>
                            <Input
                                placeholder="myapp.com"
                                value={data.domain}
                                onChange={(e) =>
                                    setData('domain', e.target.value)
                                }
                            />
                        </div>
                    </div>

                    <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                        {templates.map((template) => (
                            <Card
                                key={template.slug}
                                className={`cursor-pointer transition-colors hover:border-[var(--border-active)] ${
                                    selectedSlug === template.slug
                                        ? 'border-[var(--border-active)] ring-2 ring-[var(--primary)]/20'
                                        : ''
                                }`}
                                onClick={() => selectTemplate(template.slug)}
                            >
                                <CardHeader className="pb-2">
                                    <CardTitle className="text-base">
                                        {template.name}
                                    </CardTitle>
                                    <span className="text-xs text-muted-foreground">
                                        {template.version}
                                    </span>
                                </CardHeader>
                                <CardContent>
                                    <CardDescription>
                                        {template.description}
                                    </CardDescription>
                                    <div className="mt-3 flex flex-wrap gap-1">
                                        {template.requirements.map((req) => (
                                            <span
                                                key={req}
                                                className="rounded bg-muted px-2 py-0.5 text-xs text-muted-foreground"
                                            >
                                                {req}
                                            </span>
                                        ))}
                                    </div>
                                </CardContent>
                            </Card>
                        ))}
                    </div>

                    <div className="flex justify-between">
                        <Button
                            type="button"
                            variant="ghost"
                            onClick={() =>
                                router.visit(
                                    sitesRoutes.newMethod.url(project.id),
                                )
                            }
                        >
                            Back
                        </Button>
                        <Button
                            type="submit"
                            disabled={
                                !data.server_id || !selectedSlug || processing
                            }
                        >
                            Scan &amp; Continue
                        </Button>
                    </div>
                </form>
            </div>
        </AppLayout>
    );
}
