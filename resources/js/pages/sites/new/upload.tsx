import { Head, router } from '@inertiajs/react';
import { UploadCloud, X } from 'lucide-react';
import { useRef, useState } from 'react';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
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
import * as uploadRoutes from '@/routes/projects/sites/upload';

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
}

export default function UploadPage({ project, servers }: Props) {
    const [serverId, setServerId] = useState('');
    const [domain, setDomain] = useState('');
    const [file, setFile] = useState<File | null>(null);
    const [dragging, setDragging] = useState(false);
    const [uploading, setUploading] = useState(false);
    const fileInputRef = useRef<HTMLInputElement>(null);

    function handleFileChange(e: React.ChangeEvent<HTMLInputElement>) {
        const f = e.target.files?.[0];

        if (f) {
            setFile(f);
        }
    }

    function handleDrop(e: React.DragEvent) {
        e.preventDefault();
        setDragging(false);
        const f = e.dataTransfer.files?.[0];

        if (f?.name.endsWith('.zip')) {
            setFile(f);
        }
    }

    function handleSubmit(e: React.FormEvent) {
        e.preventDefault();

        if (!file || !serverId) {
            return;
        }

        setUploading(true);
        const formData = new FormData();
        formData.append('server_id', serverId);
        formData.append('domain', domain);
        formData.append('file', file);

        router.post(uploadRoutes.scan.url(project.id), formData, {
            onFinish: () => setUploading(false),
        });
    }

    const formatSize = (bytes: number) => {
        if (bytes < 1024 * 1024) {
            return `${(bytes / 1024).toFixed(1)} KB`;
        }

        return `${(bytes / 1024 / 1024).toFixed(1)} MB`;
    };

    return (
        <AppLayout>
            <Head title="Upload ZIP" />
            <div className="mx-auto max-w-2xl space-y-6 p-6">
                <div>
                    <h1 className="text-3xl font-bold tracking-tight">
                        Upload a ZIP
                    </h1>
                    <p className="mt-1 text-sm text-muted-foreground">
                        Upload a .zip file of your project to scan and deploy.
                    </p>
                </div>

                <form onSubmit={handleSubmit} className="space-y-4">
                    <div className="grid gap-4 sm:grid-cols-2">
                        <div className="space-y-2">
                            <Label>Server</Label>
                            <Select
                                value={serverId}
                                onValueChange={setServerId}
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
                                value={domain}
                                onChange={(e) => setDomain(e.target.value)}
                            />
                        </div>
                    </div>

                    <Card>
                        <CardHeader>
                            <CardTitle className="text-base">
                                ZIP File
                            </CardTitle>
                        </CardHeader>
                        <CardContent>
                            {!file ? (
                                <div
                                    className={`flex cursor-pointer flex-col items-center justify-center rounded-lg border-2 border-dashed p-10 transition-colors ${
                                        dragging
                                            ? 'border-[var(--border-active)] bg-[var(--primary)]/5'
                                            : 'border-border hover:border-[var(--border-active)]'
                                    }`}
                                    onDragOver={(e) => {
                                        e.preventDefault();
                                        setDragging(true);
                                    }}
                                    onDragLeave={() => setDragging(false)}
                                    onDrop={handleDrop}
                                    onClick={() =>
                                        fileInputRef.current?.click()
                                    }
                                >
                                    <UploadCloud className="mb-3 h-10 w-10 text-muted-foreground" />
                                    <p className="text-sm font-medium">
                                        Drag and drop your ZIP here
                                    </p>
                                    <p className="mt-1 text-xs text-muted-foreground">
                                        .zip up to 500MB
                                    </p>
                                    <input
                                        ref={fileInputRef}
                                        type="file"
                                        accept=".zip"
                                        className="hidden"
                                        onChange={handleFileChange}
                                    />
                                </div>
                            ) : (
                                <div className="flex items-center justify-between rounded-lg border px-4 py-3">
                                    <div>
                                        <p className="text-sm font-medium">
                                            {file.name}
                                        </p>
                                        <p className="text-xs text-muted-foreground">
                                            {formatSize(file.size)}
                                        </p>
                                    </div>
                                    <Button
                                        type="button"
                                        variant="ghost"
                                        size="icon"
                                        onClick={() => setFile(null)}
                                    >
                                        <X className="h-4 w-4" />
                                    </Button>
                                </div>
                            )}
                        </CardContent>
                    </Card>

                    <p className="text-xs text-muted-foreground">
                        Tip: Don't include node_modules, vendor, or .git
                        directories in your ZIP.
                    </p>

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
                            disabled={!serverId || !file || uploading}
                        >
                            {uploading ? 'Scanning…' : 'Scan & Continue'}
                        </Button>
                    </div>
                </form>
            </div>
        </AppLayout>
    );
}
