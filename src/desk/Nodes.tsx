import { Button, Card, Dialog, http, ProgressBar, Switch } from '@pterodactyl/sdk';
import { keepPreviousData, useQuery } from '@tanstack/react-query';
import { useState } from 'react';
import { type Address, list, type Node, type Role } from '../api';
import { Action, Ask, Dot, Empty, Pager, Pending, TextField, useRun } from '../parts';
import { bytes, useWords } from '../words';
import { useStep } from '../step';

export function Nodes({ role, look }: { role: Role; look: boolean }) {
    const { t, locale } = useWords();
    const [page, setPage] = useState(1);
    const [node, setNode] = useState<Node | null>(null);
    const [addresses, setAddresses] = useStep<Node | null>(null, (one) => (one ? String(one.id) : ''), undefined, 'node');
    const { data, error, refetch } = useQuery({ queryKey: ['staff', 'nodes', page], queryFn: () => list<Node>('nodes', { page, per_page: 20, sort: 'name' }), placeholderData: keepPreviousData });
    const size = (value: number) => bytes(value * 1024 * 1024, locale);
    if (addresses) return <Addresses node={addresses} change={!look && role.rights.includes('allocations.change')} onBack={() => setAddresses(null)} />;
    return (
        <Card title={t('part.nodes')}>
            {!data ? (
                <Pending error={error} again={() => void refetch()} />
            ) : data.rows.length === 0 ? (
                <Empty>{t('nodes.empty')}</Empty>
            ) : (
                <ul className='staffx-rows'>
                    {data.rows.map((one) => (
                        <li key={one.id}>
                            <div className='staffx-main'>
                                <strong>
                                    <bdi>{one.name}</bdi>
                                </strong>
                                <span className='staffx-facts'>
                                    <span className='staffx-state'>
                                        <Dot color={one.maintenance_mode ? 'warning' : 'success'} /> {t(one.maintenance_mode ? 'nodes.closed' : 'nodes.open')}
                                    </span>
                                    <bdi dir='ltr'>{one.fqdn}</bdi>
                                    {one.description && <bdi>{one.description}</bdi>}
                                </span>
                                <div className='staffx-meters'>
                                    {(['memory', 'disk'] as const).map((what) => (
                                        <div key={what}>
                                            <span className='staffx-soft'>
                                                {t(`nodes.${what}`)} <bdi>{t('nodes.used', { used: size(one.allocated_resources[what]), all: size(one[what]) })}</bdi>
                                            </span>
                                            <ProgressBar label={t(`nodes.${what}`)} value={Math.min(100, (one.allocated_resources[what] / Math.max(1, one[what])) * 100)} />
                                        </div>
                                    ))}
                                </div>
                            </div>
                            <div className='staffx-actions'>
                                {role.rights.includes('allocations.see') && <Action onClick={() => setAddresses(one)}>{t('nodes.addresses')}</Action>}
                                {!look && role.rights.includes('nodes.change') && <Action onClick={() => setNode(one)}>{t('change')}</Action>}
                            </div>
                        </li>
                    ))}
                </ul>
            )}
            {data && <Pager page={data.page} pages={data.pages} onPage={setPage} />}
            {node && <Change node={node} onClose={() => setNode(null)} />}
        </Card>
    );
}

function Change({ node, onClose }: { node: Node; onClose: () => void }) {
    const { t, dir } = useWords();
    const { busy, run } = useRun();
    const [now, setNow] = useState({ name: node.name, description: node.description ?? '', public: node.public, maintenance_mode: node.maintenance_mode, memory: String(node.memory), disk: String(node.disk) });
    const fine = now.name.trim() !== '' && /^\d+$/.test(now.memory) && /^\d+$/.test(now.disk);
    return (
        <Dialog open title={node.name} onClose={() => !busy && onClose()}>
            <div dir={dir} className='staffx-form'>
                <TextField label={t('servers.name')} max={100} value={now.name} onChange={(name) => setNow({ ...now, name })} />
                <TextField label={t('servers.description')} value={now.description} onChange={(description) => setNow({ ...now, description })} />
                <div className='staffx-pairs'>
                    <TextField type='number' label={t('nodes.memory_field')} value={now.memory} onChange={(memory) => setNow({ ...now, memory })} />
                    <TextField type='number' label={t('nodes.disk_field')} value={now.disk} onChange={(disk) => setNow({ ...now, disk })} />
                </div>
                <Switch label={t('nodes.public')} checked={now.public} onChange={(on) => setNow({ ...now, public: on })} />
                <Switch label={t('nodes.maintenance')} description={t('nodes.maintenance_help')} checked={now.maintenance_mode} onChange={(on) => setNow({ ...now, maintenance_mode: on })} />
            </div>
            <Dialog.Footer>
                <Button.Text disabled={busy} onClick={onClose}>
                    {t('cancel')}
                </Button.Text>
                <Button disabled={!fine} isLoading={busy} onClick={() => void run(() => http.put(`/api/admin/nodes/${node.id}`, { ...now, name: now.name.trim(), memory: Number(now.memory), disk: Number(now.disk) }), 'saved', onClose)}>
                    {t('save')}
                </Button>
            </Dialog.Footer>
        </Dialog>
    );
}

function Addresses({ node, change, onBack }: { node: Node; change: boolean; onBack: () => void }) {
    const { t, dir } = useWords();
    const { busy, run } = useRun();
    const [page, setPage] = useState(1);
    const [adding, setAdding] = useState<{ ip: string; ports: string; alias: string } | null>(null);
    const [name, setName] = useState<Address | null>(null);
    const [gone, setGone] = useState<Address | null>(null);
    const at = `nodes/${node.id}/allocations`;
    const { data, error, refetch } = useQuery({ queryKey: ['staff', 'addresses', node.id, page], queryFn: () => list<Address>(at, { page, per_page: 30, sort: 'port' }), placeholderData: keepPreviousData });
    const text = (one: Address) => `${one.ip}:${one.port}`;
    return (
        <Card
            title={t('nodes.addresses_of', { name: node.name })}
            actions={
                <div className='staffx-actions'>
                    <Button isSecondary onClick={onBack}>
                        {t('back')}
                    </Button>
                    {change && <Button onClick={() => setAdding({ ip: '', ports: '', alias: '' })}>{t('add')}</Button>}
                </div>
            }
        >
            {!data ? (
                <Pending error={error} again={() => void refetch()} />
            ) : data.rows.length === 0 ? (
                <Empty>{t('nodes.none')}</Empty>
            ) : (
                <ul className='staffx-rows'>
                    {data.rows.map((one) => (
                        <li key={one.id}>
                            <div className='staffx-main'>
                                <strong>
                                    <bdi dir='ltr'>{text(one)}</bdi>
                                </strong>
                                <span className='staffx-facts'>
                                    {one.alias && <bdi dir='ltr'>{one.alias}</bdi>}
                                    {one.assigned ? <bdi>{one.server_name}</bdi> : <span>{t('nodes.free')}</span>}
                                </span>
                            </div>
                            {change && (
                                <div className='staffx-actions'>
                                    {!one.assigned && (
                                        <Action danger onClick={() => setGone(one)}>
                                            {t('remove')}
                                        </Action>
                                    )}
                                    <Action onClick={() => setName(one)}>{t('change')}</Action>
                                </div>
                            )}
                        </li>
                    ))}
                </ul>
            )}
            {data && <Pager page={data.page} pages={data.pages} onPage={setPage} />}
            {adding && (
                <Dialog open title={t('nodes.addresses_of', { name: node.name })} onClose={() => !busy && setAdding(null)}>
                    <div dir={dir} className='staffx-form'>
                        <TextField label={t('nodes.ip')} value={adding.ip} onChange={(ip) => setAdding({ ...adding, ip })} />
                        <TextField label={t('nodes.ports')} help={t('nodes.ports_help')} max={500} value={adding.ports} onChange={(ports) => setAdding({ ...adding, ports })} />
                        <TextField label={`${t('nodes.alias')} (${t('optional')})`} value={adding.alias} onChange={(alias) => setAdding({ ...adding, alias })} />
                    </div>
                    <Dialog.Footer>
                        <Button.Text disabled={busy} onClick={() => setAdding(null)}>
                            {t('cancel')}
                        </Button.Text>
                        <Button
                            disabled={!adding.ip.trim() || !adding.ports.trim()}
                            isLoading={busy}
                            onClick={() => void run(() => http.post(`/api/admin/${at}`, { ip: [adding.ip.trim()], ports: adding.ports.split(/[\s,،]+/).filter(Boolean), alias: adding.alias.trim() || null }), 'nodes.added', () => setAdding(null))}
                        >
                            {t('add')}
                        </Button>
                    </Dialog.Footer>
                </Dialog>
            )}
            {name && (
                <Dialog open title={text(name)} onClose={() => !busy && setName(null)}>
                    <div dir={dir} className='staffx-form'>
                        <TextField label={t('nodes.alias')} value={name.alias ?? ''} onChange={(alias) => setName({ ...name, alias })} />
                    </div>
                    <Dialog.Footer>
                        <Button.Text disabled={busy} onClick={() => setName(null)}>
                            {t('cancel')}
                        </Button.Text>
                        <Button isLoading={busy} onClick={() => void run(() => http.put(`/api/admin/${at}/${name.id}`, { alias: name.alias?.trim() || null }), 'saved', () => setName(null))}>
                            {t('save')}
                        </Button>
                    </Dialog.Footer>
                </Dialog>
            )}
            {gone && (
                <Ask title={t('nodes.remove_ask', { name: text(gone) })} confirm={t('remove')} busy={busy} onClose={() => setGone(null)} onYes={() => void run(() => http.delete(`/api/admin/${at}/${gone.id}`), undefined, () => setGone(null))}>
                    {t('nodes.remove_text')}
                </Ask>
            )}
        </Card>
    );
}
