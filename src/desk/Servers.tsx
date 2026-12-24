import { Button, Card, Dialog, http, RouterLinkButton } from '@pterodactyl/sdk';
import { keepPreviousData, useQuery } from '@tanstack/react-query';
import { useState } from 'react';
import { list, type Role, type Server } from '../api';
import { Action, Ask, Dot, Empty, Pager, Pending, Search, TextField, useRun } from '../parts';
import { bytes, useWords } from '../words';
import { NewServer } from './NewServer';

/** The page of a server that this role can use first. */
const pages: [string, string][] = [
    ['console.read', ''],
    ['servers.files', '/files'],
    ['databases.see', '/databases'],
    ['servers.backups', '/backups'],
    ['allocations.see', '/network'],
    ['servers.startup', '/startup'],
    ['power.start', ''],
    ['power.restart', ''],
    ['activity.see', '/activity'],
];

export const fields = ['memory', 'swap', 'disk', 'cpu'] as const;
export const counts = ['databases', 'allocations', 'backups'] as const;

export function Servers({ role, look }: { role: Role; look: boolean }) {
    const { t, locale, dir } = useWords();
    const [q, setQ] = useState('');
    const [page, setPage] = useState(1);
    const [limits, setLimits] = useState<Server | null>(null);
    const [closing, setClosing] = useState<Server | null>(null);
    const [stopping, setStopping] = useState<Server | null>(null);
    const [gone, setGone] = useState<Server | null>(null);
    const [adding, setAdding] = useState(false);
    const [typed, setTyped] = useState('');
    const { busy, run } = useRun();
    const { data, error, refetch } = useQuery({ queryKey: ['staff', 'servers', q, page], queryFn: () => list<Server>('servers', { page, per_page: 20, sort: 'name', include: 'user,node,egg,allocation', 'filter[*]': q || undefined }), placeholderData: keepPreviousData });
    const may = (right: string) => !look && role.rights.includes(right);
    const first = pages.find(([right]) => role.rights.includes(right));
    const state = (one: Server): [string, string] => (one.suspended ? ['warning', 'suspended'] : one.status === 'installing' ? ['accent', 'installing'] : one.status ? ['destructive', 'failed'] : ['success', 'ready']);
    const size = (value: number) => (value > 0 ? bytes(value * 1024 * 1024, locale) : t('unlimited'));
    return (
        <Card title={t('part.servers')} actions={may('servers.create') && !role.listed ? <Button onClick={() => setAdding(true)}>{t('servers.new')}</Button> : undefined}>
            <Search
                label={t(role.rights.includes('people.see') ? 'servers.search' : 'servers.search_own')}
                onSearch={(text) => {
                    setQ(text);
                    setPage(1);
                }}
            />
            {!data ? (
                <Pending error={error} again={() => void refetch()} />
            ) : data.rows.length === 0 ? (
                <Empty>{t(q ? 'nothing' : 'servers.empty')}</Empty>
            ) : (
                <ul className='staffx-rows'>
                    {data.rows.map((one) => {
                        const [color, word] = state(one);
                        const mine = role.theirs.includes(one.id);
                        const { user, node, egg, allocation } = one.relationships ?? {};
                        return (
                            <li key={one.id}>
                                <div className='staffx-main'>
                                    <strong>
                                        <bdi>{one.name}</bdi>
                                    </strong>
                                    <span className='staffx-facts'>
                                        <span className='staffx-state'>
                                            <Dot color={color} /> {t(`servers.${word}`)}
                                        </span>
                                        <bdi>{user?.username}</bdi>
                                        <bdi>{egg?.name}</bdi>
                                        <bdi>{node?.name}</bdi>
                                        {allocation && <bdi dir='ltr'>{`${allocation.alias || allocation.ip}:${allocation.port}`}</bdi>}
                                        <bdi>{size(one.limits.memory)}</bdi>
                                    </span>
                                    {mine && ['servers.delete', 'servers.suspend', 'servers.limits'].some(may) && <span className='staffx-help'>{t('desk.theirs')}</span>}
                                </div>
                                <div className='staffx-actions'>
                                    {!mine && may('servers.delete') && (
                                        <Action danger onClick={() => (setTyped(''), setGone(one))}>
                                            {t('delete')}
                                        </Action>
                                    )}
                                    {!mine && may('servers.suspend') && <Action onClick={() => (one.suspended ? void run(() => http.post(`/api/admin/servers/${one.id}/suspension`, { suspended: false }), 'servers.unsuspended_done') : setClosing(one))}>{t(one.suspended ? 'servers.unsuspend' : 'servers.suspend')}</Action>}
                                    {!mine && may('servers.limits') && <Action onClick={() => setLimits(one)}>{t('servers.limits')}</Action>}
                                    {/* Who may force a stop has both buttons in the console. See Rights::ON_SERVER for why these do not. */}
                                    {may('power.stop') && !role.rights.includes('power.kill') && !one.suspended && <Action onClick={() => setStopping(one)}>{t('servers.stop')}</Action>}
                                    {first && (
                                        <RouterLinkButton isSecondary size='small' to={`/server/${one.identifier}${first[1]}`}>
                                            {t('servers.open')}
                                        </RouterLinkButton>
                                    )}
                                </div>
                            </li>
                        );
                    })}
                </ul>
            )}
            {data && <Pager page={data.page} pages={data.pages} onPage={setPage} />}
            {limits && <Limits server={limits} onClose={() => setLimits(null)} />}
            {adding && <NewServer onClose={() => setAdding(false)} />}
            {closing && (
                <Ask title={t('servers.suspend_ask', { name: closing.name })} confirm={t('servers.suspend')} busy={busy} onClose={() => setClosing(null)} onYes={() => void run(() => http.post(`/api/admin/servers/${closing.id}/suspension`, { suspended: true }), 'servers.suspended_done', () => setClosing(null))}>
                    {t('servers.suspend_text')}
                </Ask>
            )}
            {stopping && (
                <Ask title={t('servers.stop_ask', { name: stopping.name })} confirm={t('servers.stop')} busy={busy} onClose={() => setStopping(null)} onYes={() => void run(() => http.post(`/api/client/servers/${stopping.identifier}/power`, { signal: 'stop' }), 'servers.stop_done', () => setStopping(null))}>
                    {t('servers.stop_text')}
                </Ask>
            )}
            {gone && (
                <Dialog open title={t('servers.delete_ask', { name: gone.name })} onClose={() => !busy && setGone(null)}>
                    <div dir={dir} className='staffx-form'>
                        <p>{t('servers.delete_text')}</p>
                        <TextField label={t('servers.name')} value={typed} onChange={setTyped} />
                    </div>
                    <Dialog.Footer>
                        <Button.Text disabled={busy} onClick={() => setGone(null)}>
                            {t('cancel')}
                        </Button.Text>
                        <Button.Danger disabled={typed.trim() !== gone.name.trim()} isLoading={busy} onClick={() => void run(() => http.delete(`/api/admin/servers/${gone.id}`), 'servers.deleted', () => setGone(null))}>
                            {t('delete')}
                        </Button.Danger>
                    </Dialog.Footer>
                </Dialog>
            )}
        </Card>
    );
}

function Limits({ server, onClose }: { server: Server; onClose: () => void }) {
    const { t, dir } = useWords();
    const { busy, run } = useRun();
    const [now, setNow] = useState<Record<string, string>>(() => ({
        ...Object.fromEntries(fields.map((field) => [field, String(server.limits[field])])),
        ...Object.fromEntries(counts.map((field) => [field, String(server.feature_limits[field] ?? 0)])),
    }));
    const save = () =>
        run(
            () =>
                http.put(`/api/admin/servers/${server.id}/build`, {
                    ...Object.fromEntries(fields.map((field) => [field, Number(now[field])])),
                    database_limit: Number(now['databases']),
                    allocation_limit: Number(now['allocations']),
                    backup_limit: Number(now['backups']),
                }),
            'saved',
            onClose
        );
    return (
        <Dialog open title={server.name} onClose={() => !busy && onClose()}>
            <div dir={dir} className='staffx-form'>
                <Numbers now={now} onChange={setNow} />
            </div>
            <Dialog.Footer>
                <Button.Text disabled={busy} onClick={onClose}>
                    {t('cancel')}
                </Button.Text>
                <Button isLoading={busy} onClick={() => void save()}>
                    {t('save')}
                </Button>
            </Dialog.Footer>
        </Dialog>
    );
}

export function Numbers({ now, onChange }: { now: Record<string, string>; onChange: (now: Record<string, string>) => void }) {
    const { t } = useWords();
    return (
        <>
            <div className='staffx-pairs'>
                {fields.map((field) => (
                    <TextField key={field} type='number' label={t(`servers.${field}`)} help={t(field === 'swap' ? 'servers.swap_help' : 'servers.zero')} value={now[field] ?? ''} onChange={(value) => onChange({ ...now, [field]: value })} />
                ))}
            </div>
            <div className='staffx-pairs staffx-three'>
                {counts.map((field) => (
                    <TextField key={field} type='number' label={t(`servers.${field}`)} value={now[field] ?? ''} onChange={(value) => onChange({ ...now, [field]: value })} />
                ))}
            </div>
        </>
    );
}
