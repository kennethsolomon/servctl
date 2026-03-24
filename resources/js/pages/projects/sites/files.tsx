import { Head } from '@inertiajs/react';
import {
    ChevronRight,
    Download,
    File,
    FileCode,
    FileText,
    Folder,
    FolderPlus,
    FilePlus,
    Loader2,
    RefreshCw,
    Trash2,
    Upload,
    X,
    Pencil,
    Save,
} from 'lucide-react';
import { useCallback, useEffect, useRef, useState } from 'react';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { getCsrfToken } from '@/lib/utils';
import type { BreadcrumbItem } from '@/types';

type Project = { id: number; name: string };
type Server = { id: number; name: string; ip: string };
type Site = { id: number; domain: string; type: string; server: Server };

type FileEntry = {
    name: string;
    type: 'file' | 'dir';
    size: number | null;
    modified_at: string | null;
    permissions: string | null;
};

function formatSize(bytes: number | null): string {
    if (bytes === null || bytes === 0) {
        return '-';
    }

    if (bytes < 1024) {
        return `${bytes} B`;
    }

    if (bytes < 1024 * 1024) {
        return `${(bytes / 1024).toFixed(1)} KB`;
    }

    return `${(bytes / (1024 * 1024)).toFixed(1)} MB`;
}

function fileIcon(name: string) {
    const ext = name.split('.').pop()?.toLowerCase();
    const codeExts = [
        'php',
        'js',
        'ts',
        'tsx',
        'jsx',
        'vue',
        'py',
        'rb',
        'go',
        'rs',
        'java',
        'css',
        'scss',
    ];

    if (codeExts.includes(ext ?? '')) {
        return <FileCode className="h-4 w-4 text-blue-400" />;
    }

    const textExts = [
        'md',
        'txt',
        'log',
        'env',
        'json',
        'yaml',
        'yml',
        'xml',
        'toml',
        'ini',
        'cfg',
        'conf',
    ];

    if (textExts.includes(ext ?? '') || name.startsWith('.env')) {
        return <FileText className="h-4 w-4 text-muted-foreground" />;
    }

    return <File className="h-4 w-4 text-muted-foreground" />;
}

export default function FileExplorer({
    project,
    site,
    basePath,
}: {
    project: Project;
    site: Site;
    basePath: string;
}) {
    const [currentPath, setCurrentPath] = useState(`${basePath}/current`);
    const [entries, setEntries] = useState<FileEntry[]>([]);
    const [loading, setLoading] = useState(true);
    const [error, setError] = useState<string | null>(null);

    // Editor state
    const [editingFile, setEditingFile] = useState<string | null>(null);
    const [fileContent, setFileContent] = useState('');
    const [originalContent, setOriginalContent] = useState('');
    const [saving, setSaving] = useState(false);
    const [fileLoading, setFileLoading] = useState(false);
    const [isBinary, setIsBinary] = useState(false);

    // Dialogs
    const [newFileDialog, setNewFileDialog] = useState(false);
    const [newFolderDialog, setNewFolderDialog] = useState(false);
    const [deleteDialog, setDeleteDialog] = useState<FileEntry | null>(null);
    const [renameDialog, setRenameDialog] = useState<FileEntry | null>(null);
    const [newName, setNewName] = useState('');

    const fileInputRef = useRef<HTMLInputElement>(null);

    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Projects', href: '/projects' },
        { title: project.name, href: `/projects/${project.id}` },
        {
            title: site.domain,
            href: `/projects/${project.id}/sites/${site.id}`,
        },
        {
            title: 'Files',
            href: `/projects/${project.id}/sites/${site.id}/file-manager`,
        },
    ];

    const apiBase = `/projects/${project.id}/sites/${site.id}/files`;

    const fetchEntries = useCallback(
        async (path: string) => {
            setLoading(true);
            setError(null);

            try {
                const res = await fetch(
                    `${apiBase}?path=${encodeURIComponent(path)}`,
                    {
                        headers: {
                            Accept: 'application/json',
                            'X-XSRF-TOKEN': getCsrfToken(),
                        },
                        credentials: 'same-origin',
                    },
                );
                const data = await res.json();

                if (!res.ok) {
                    setError(data.error ?? 'Failed to load directory.');
                    setEntries([]);

                    return;
                }

                setEntries(data.entries ?? []);
                setCurrentPath(path);
            } catch {
                setError('Network error.');
                setEntries([]);
            } finally {
                setLoading(false);
            }
        },
        [apiBase],
    );

    useEffect(() => {
        fetchEntries(currentPath);
    }, []); // eslint-disable-line react-hooks/exhaustive-deps

    async function openFile(name: string) {
        const filePath = `${currentPath}/${name}`;
        setFileLoading(true);
        setIsBinary(false);
        setEditingFile(filePath);

        try {
            const res = await fetch(
                `${apiBase}/read?path=${encodeURIComponent(filePath)}`,
                {
                    headers: {
                        Accept: 'application/json',
                        'X-XSRF-TOKEN': getCsrfToken(),
                    },
                    credentials: 'same-origin',
                },
            );
            const data = await res.json();

            if (data.binary) {
                setIsBinary(true);
                setFileContent('');
                setOriginalContent('');
            } else {
                setFileContent(data.content ?? '');
                setOriginalContent(data.content ?? '');
            }
        } catch {
            setFileContent('Error loading file.');
            setOriginalContent('');
        } finally {
            setFileLoading(false);
        }
    }

    async function saveFile() {
        if (!editingFile) {
            return;
        }

        setSaving(true);

        try {
            const res = await fetch(`${apiBase}/write`, {
                method: 'PUT',
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                    'X-XSRF-TOKEN': getCsrfToken(),
                },
                credentials: 'same-origin',
                body: JSON.stringify({
                    path: editingFile,
                    content: fileContent,
                }),
            });

            if (res.ok) {
                setOriginalContent(fileContent);
            }
        } finally {
            setSaving(false);
        }
    }

    async function handleDelete() {
        if (!deleteDialog) {
            return;
        }

        const path = `${currentPath}/${deleteDialog.name}`;

        try {
            await fetch(apiBase, {
                method: 'DELETE',
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                    'X-XSRF-TOKEN': getCsrfToken(),
                },
                credentials: 'same-origin',
                body: JSON.stringify({ path }),
            });
            setDeleteDialog(null);
            fetchEntries(currentPath);
        } catch {
            /* handled by UI */
        }
    }

    async function handleCreateFolder() {
        try {
            await fetch(`${apiBase}/directory`, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                    'X-XSRF-TOKEN': getCsrfToken(),
                },
                credentials: 'same-origin',
                body: JSON.stringify({ path: currentPath, name: newName }),
            });
            setNewFolderDialog(false);
            setNewName('');
            fetchEntries(currentPath);
        } catch {
            /* handled by UI */
        }
    }

    async function handleCreateFile() {
        const filePath = `${currentPath}/${newName}`;

        try {
            await fetch(`${apiBase}/write`, {
                method: 'PUT',
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                    'X-XSRF-TOKEN': getCsrfToken(),
                },
                credentials: 'same-origin',
                body: JSON.stringify({ path: filePath, content: '' }),
            });
            setNewFileDialog(false);
            setNewName('');
            fetchEntries(currentPath);
        } catch {
            /* handled by UI */
        }
    }

    async function handleRename() {
        if (!renameDialog) {
            return;
        }

        const oldPath = `${currentPath}/${renameDialog.name}`;

        try {
            await fetch(`${apiBase}/rename`, {
                method: 'PUT',
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                    'X-XSRF-TOKEN': getCsrfToken(),
                },
                credentials: 'same-origin',
                body: JSON.stringify({ old_path: oldPath, new_name: newName }),
            });
            setRenameDialog(null);
            setNewName('');
            fetchEntries(currentPath);
        } catch {
            /* handled by UI */
        }
    }

    async function handleUpload(e: React.ChangeEvent<HTMLInputElement>) {
        const file = e.target.files?.[0];

        if (!file) {
            return;
        }

        const formData = new FormData();
        formData.append('file', file);
        formData.append('path', currentPath);

        try {
            await fetch(`${apiBase}/upload`, {
                method: 'POST',
                headers: { 'X-XSRF-TOKEN': getCsrfToken() },
                credentials: 'same-origin',
                body: formData,
            });
            fetchEntries(currentPath);
        } catch {
            /* handled by UI */
        }

        if (fileInputRef.current) {
            fileInputRef.current.value = '';
        }
    }

    function navigateUp() {
        const parent = currentPath.split('/').slice(0, -1).join('/');

        if (parent.startsWith(basePath)) {
            fetchEntries(parent);
        }
    }

    function navigateToFolder(name: string) {
        fetchEntries(`${currentPath}/${name}`);
    }

    const pathParts = currentPath
        .replace(basePath, '')
        .split('/')
        .filter(Boolean);
    const hasChanges = fileContent !== originalContent;
    const canGoUp = currentPath !== basePath;

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={`Files — ${site.domain}`} />
            <div className="flex h-full flex-1 flex-col gap-3 p-6">
                {/* Header */}
                <div className="mb-2 flex items-start justify-between border-b border-border pb-4">
                    <div>
                        <h1 className="text-3xl font-bold tracking-tight">
                            Files
                        </h1>
                        <p className="mt-1 text-xs text-muted-foreground">
                            {site.domain} — {site.server.ip}
                        </p>
                    </div>
                    <div className="flex items-center gap-2">
                        <input
                            ref={fileInputRef}
                            type="file"
                            className="hidden"
                            onChange={handleUpload}
                        />
                        <Button
                            variant="outline"
                            size="sm"
                            onClick={() => fileInputRef.current?.click()}
                        >
                            <Upload className="mr-1.5 h-3.5 w-3.5" />
                            Upload
                        </Button>
                        <Button
                            variant="outline"
                            size="sm"
                            onClick={() => {
                                setNewName('');
                                setNewFileDialog(true);
                            }}
                        >
                            <FilePlus className="mr-1.5 h-3.5 w-3.5" />
                            New File
                        </Button>
                        <Button
                            variant="outline"
                            size="sm"
                            onClick={() => {
                                setNewName('');
                                setNewFolderDialog(true);
                            }}
                        >
                            <FolderPlus className="mr-1.5 h-3.5 w-3.5" />
                            New Folder
                        </Button>
                        <Button
                            variant="ghost"
                            size="sm"
                            onClick={() => fetchEntries(currentPath)}
                        >
                            <RefreshCw
                                className={`h-3.5 w-3.5 ${loading ? 'animate-spin' : ''}`}
                            />
                        </Button>
                    </div>
                </div>

                {/* Breadcrumb path */}
                <div className="flex items-center gap-1 font-mono text-xs text-muted-foreground">
                    <button
                        onClick={() => fetchEntries(basePath)}
                        className="hover:text-foreground"
                    >
                        {basePath.split('/').pop()}
                    </button>
                    {pathParts.map((part, i) => (
                        <span key={i} className="flex items-center gap-1">
                            <ChevronRight className="h-3 w-3" />
                            <button
                                onClick={() =>
                                    fetchEntries(
                                        `${basePath}/${pathParts.slice(0, i + 1).join('/')}`,
                                    )
                                }
                                className="hover:text-foreground"
                            >
                                {part}
                            </button>
                        </span>
                    ))}
                </div>

                {/* Main content */}
                <div className="flex min-h-0 flex-1 gap-4">
                    {/* File list */}
                    <div
                        className={`min-h-0 flex-1 overflow-y-auto rounded-lg border border-border bg-card ${editingFile ? 'hidden lg:block lg:w-1/2' : 'w-full'}`}
                    >
                        {error && (
                            <div className="p-4 text-sm text-red-400">
                                {error}
                            </div>
                        )}

                        {loading && !error && (
                            <div className="flex items-center justify-center gap-2 py-12">
                                <Loader2 className="h-4 w-4 animate-spin text-muted-foreground" />
                                <span className="text-sm text-muted-foreground">
                                    Loading...
                                </span>
                            </div>
                        )}

                        {!loading && !error && (
                            <table className="w-full text-sm">
                                <thead>
                                    <tr className="border-b border-border text-left text-xs text-muted-foreground">
                                        <th className="px-4 py-2 font-medium">
                                            Name
                                        </th>
                                        <th className="w-24 px-4 py-2 text-right font-medium">
                                            Size
                                        </th>
                                        <th className="hidden w-44 px-4 py-2 text-right font-medium md:table-cell">
                                            Modified
                                        </th>
                                        <th className="w-20 px-4 py-2 text-right font-medium">
                                            Actions
                                        </th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {canGoUp && (
                                        <tr
                                            className="cursor-pointer border-b border-border/50 hover:bg-muted/30"
                                            onClick={navigateUp}
                                        >
                                            <td className="flex items-center gap-2 px-4 py-2 text-muted-foreground">
                                                <Folder className="h-4 w-4" />
                                                ..
                                            </td>
                                            <td />
                                            <td className="hidden md:table-cell" />
                                            <td />
                                        </tr>
                                    )}
                                    {entries.map((entry) => (
                                        <tr
                                            key={entry.name}
                                            className="group cursor-pointer border-b border-border/50 hover:bg-muted/30"
                                            onClick={() =>
                                                entry.type === 'dir'
                                                    ? navigateToFolder(
                                                          entry.name,
                                                      )
                                                    : openFile(entry.name)
                                            }
                                        >
                                            <td className="px-4 py-2">
                                                <div className="flex items-center gap-2">
                                                    {entry.type === 'dir' ? (
                                                        <Folder className="h-4 w-4 text-amber-400" />
                                                    ) : (
                                                        fileIcon(entry.name)
                                                    )}
                                                    <span className="font-mono text-xs">
                                                        {entry.name}
                                                    </span>
                                                </div>
                                            </td>
                                            <td className="px-4 py-2 text-right font-mono text-xs text-muted-foreground">
                                                {formatSize(entry.size)}
                                            </td>
                                            <td className="hidden px-4 py-2 text-right text-xs text-muted-foreground md:table-cell">
                                                {entry.modified_at ?? '-'}
                                            </td>
                                            <td className="px-4 py-2 text-right">
                                                <div className="flex items-center justify-end gap-1 opacity-0 transition-opacity group-hover:opacity-100">
                                                    <button
                                                        onClick={(e) => {
                                                            e.stopPropagation();
                                                            setNewName(
                                                                entry.name,
                                                            );
                                                            setRenameDialog(
                                                                entry,
                                                            );
                                                        }}
                                                        className="rounded p-1 hover:bg-muted"
                                                        title="Rename"
                                                    >
                                                        <Pencil className="h-3 w-3 text-muted-foreground" />
                                                    </button>
                                                    {entry.type === 'file' && (
                                                        <a
                                                            href={`${apiBase}/download?path=${encodeURIComponent(`${currentPath}/${entry.name}`)}`}
                                                            onClick={(e) =>
                                                                e.stopPropagation()
                                                            }
                                                            className="rounded p-1 hover:bg-muted"
                                                            title="Download"
                                                        >
                                                            <Download className="h-3 w-3 text-muted-foreground" />
                                                        </a>
                                                    )}
                                                    <button
                                                        onClick={(e) => {
                                                            e.stopPropagation();
                                                            setDeleteDialog(
                                                                entry,
                                                            );
                                                        }}
                                                        className="rounded p-1 hover:bg-muted"
                                                        title="Delete"
                                                    >
                                                        <Trash2 className="h-3 w-3 text-red-400" />
                                                    </button>
                                                </div>
                                            </td>
                                        </tr>
                                    ))}
                                    {entries.length === 0 && !canGoUp && (
                                        <tr>
                                            <td
                                                colSpan={4}
                                                className="py-8 text-center text-sm text-muted-foreground"
                                            >
                                                Empty directory.
                                            </td>
                                        </tr>
                                    )}
                                </tbody>
                            </table>
                        )}
                    </div>

                    {/* File editor */}
                    {editingFile && (
                        <div className="flex min-h-0 w-full flex-col rounded-lg border border-border bg-card lg:w-1/2">
                            <div className="flex items-center justify-between border-b border-border px-4 py-2">
                                <div className="flex min-w-0 items-center gap-2">
                                    <span className="truncate font-mono text-xs text-muted-foreground">
                                        {editingFile.replace(
                                            `${basePath}/`,
                                            '',
                                        )}
                                    </span>
                                    {hasChanges && (
                                        <span className="shrink-0 rounded bg-amber-500/20 px-1.5 py-0.5 text-[10px] text-amber-400">
                                            unsaved
                                        </span>
                                    )}
                                </div>
                                <div className="flex items-center gap-1">
                                    {!isBinary && (
                                        <Button
                                            variant="ghost"
                                            size="sm"
                                            onClick={saveFile}
                                            disabled={!hasChanges || saving}
                                        >
                                            {saving ? (
                                                <Loader2 className="mr-1 h-3 w-3 animate-spin" />
                                            ) : (
                                                <Save className="mr-1 h-3 w-3" />
                                            )}
                                            Save
                                        </Button>
                                    )}
                                    <a
                                        href={`${apiBase}/download?path=${encodeURIComponent(editingFile)}`}
                                        className="inline-flex items-center rounded px-2 py-1 text-xs text-muted-foreground hover:bg-muted"
                                    >
                                        <Download className="mr-1 h-3 w-3" />
                                        Download
                                    </a>
                                    <Button
                                        variant="ghost"
                                        size="sm"
                                        onClick={() => setEditingFile(null)}
                                    >
                                        <X className="h-3.5 w-3.5" />
                                    </Button>
                                </div>
                            </div>
                            <div className="flex-1 overflow-auto">
                                {fileLoading ? (
                                    <div className="flex items-center justify-center gap-2 py-12">
                                        <Loader2 className="h-4 w-4 animate-spin text-muted-foreground" />
                                    </div>
                                ) : isBinary ? (
                                    <div className="flex flex-col items-center justify-center gap-3 py-12 text-muted-foreground">
                                        <File className="h-8 w-8" />
                                        <p className="text-sm">
                                            Binary file — download to view.
                                        </p>
                                    </div>
                                ) : (
                                    <div className="relative">
                                        <textarea
                                            value={fileContent}
                                            onChange={(e) =>
                                                setFileContent(e.target.value)
                                            }
                                            className="min-h-[calc(100vh-320px)] w-full resize-none bg-[#0a0a0a] p-4 font-mono text-xs leading-relaxed text-foreground outline-none"
                                            spellCheck={false}
                                        />
                                    </div>
                                )}
                            </div>
                        </div>
                    )}
                </div>

                {/* Status bar */}
                <div className="flex items-center justify-between px-1 font-mono text-[10px] text-muted-foreground/50">
                    <span>{currentPath}</span>
                    <span>{entries.length} items</span>
                </div>
            </div>

            {/* New File Dialog */}
            <Dialog open={newFileDialog} onOpenChange={setNewFileDialog}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>New File</DialogTitle>
                    </DialogHeader>
                    <div className="py-4">
                        <Label htmlFor="new-file-name">File name</Label>
                        <Input
                            id="new-file-name"
                            value={newName}
                            onChange={(e) => setNewName(e.target.value)}
                            placeholder="filename.txt"
                            onKeyDown={(e) =>
                                e.key === 'Enter' && handleCreateFile()
                            }
                            autoFocus
                        />
                    </div>
                    <DialogFooter>
                        <Button
                            variant="outline"
                            onClick={() => setNewFileDialog(false)}
                        >
                            Cancel
                        </Button>
                        <Button
                            onClick={handleCreateFile}
                            disabled={!newName.trim()}
                        >
                            Create
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>

            {/* New Folder Dialog */}
            <Dialog open={newFolderDialog} onOpenChange={setNewFolderDialog}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>New Folder</DialogTitle>
                    </DialogHeader>
                    <div className="py-4">
                        <Label htmlFor="new-folder-name">Folder name</Label>
                        <Input
                            id="new-folder-name"
                            value={newName}
                            onChange={(e) => setNewName(e.target.value)}
                            placeholder="folder-name"
                            onKeyDown={(e) =>
                                e.key === 'Enter' && handleCreateFolder()
                            }
                            autoFocus
                        />
                    </div>
                    <DialogFooter>
                        <Button
                            variant="outline"
                            onClick={() => setNewFolderDialog(false)}
                        >
                            Cancel
                        </Button>
                        <Button
                            onClick={handleCreateFolder}
                            disabled={!newName.trim()}
                        >
                            Create
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>

            {/* Delete Dialog */}
            <Dialog
                open={deleteDialog !== null}
                onOpenChange={() => setDeleteDialog(null)}
            >
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>
                            Delete{' '}
                            {deleteDialog?.type === 'dir' ? 'Folder' : 'File'}
                        </DialogTitle>
                    </DialogHeader>
                    <p className="text-sm text-muted-foreground">
                        Are you sure you want to delete{' '}
                        <span className="font-mono font-medium text-foreground">
                            {deleteDialog?.name}
                        </span>
                        ?
                        {deleteDialog?.type === 'dir' &&
                            ' The directory must be empty.'}
                    </p>
                    <DialogFooter>
                        <Button
                            variant="outline"
                            onClick={() => setDeleteDialog(null)}
                        >
                            Cancel
                        </Button>
                        <Button variant="destructive" onClick={handleDelete}>
                            Delete
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>

            {/* Rename Dialog */}
            <Dialog
                open={renameDialog !== null}
                onOpenChange={() => setRenameDialog(null)}
            >
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>Rename</DialogTitle>
                    </DialogHeader>
                    <div className="py-4">
                        <Label htmlFor="rename-input">New name</Label>
                        <Input
                            id="rename-input"
                            value={newName}
                            onChange={(e) => setNewName(e.target.value)}
                            onKeyDown={(e) =>
                                e.key === 'Enter' && handleRename()
                            }
                            autoFocus
                        />
                    </div>
                    <DialogFooter>
                        <Button
                            variant="outline"
                            onClick={() => setRenameDialog(null)}
                        >
                            Cancel
                        </Button>
                        <Button
                            onClick={handleRename}
                            disabled={
                                !newName.trim() ||
                                newName === renameDialog?.name
                            }
                        >
                            Rename
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </AppLayout>
    );
}
