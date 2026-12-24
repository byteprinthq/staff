import { Button, Card, Dialog, http, Switch } from '@pterodactyl/sdk';
import { keepPreviousData, useQuery } from '@tanstack/react-query';
import { useState } from 'react';
import { type Egg, list, type Role } from '../api';
import { Action, Dot, Empty, Pager, Pending, TextField, useRun } from '../parts';
import { useWords } from '../words';

interface Props {
    role: Role;
    look: boolean;
}

export function Eggs({ role, look }: Props) {
    const { t, dir } = useWords();
    const { busy, run } = useRun();
    const [page, setPage] = useState(1);
    const [egg, setEgg] = useState<Egg | null>(null);
    const { data, error, refetch } = useQuery({ queryKey: ['staff', 'eggs', page], queryFn: () => list<Egg>('eggs', { page, per_page: 20, sort: 'name' }), placeholderData: keepPreviousData });
    return (
        <Card title={t('part.eggs')}>
            {!data ? (
                <Pending error={error} again={() => void refetch()} />
            ) : data.rows.length === 0 ? (
                <Empty>{t('eggs.empty')}</Empty>
            ) : (
                <ul className='staffx-rows'>
                    {data.rows.map((one) => (
                        <li key={one.id}>
                            <div className='staffx-main'>
                                <strong>
                                    <bdi>{one.name}</bdi>
                                </strong>
                                {one.description && <span className='staffx-soft staffx-short'>{one.description}</span>}
                            </div>
                            {!look && role.rights.includes('eggs.change') && (
                                <div className='staffx-actions'>
                                    <Action onClick={() => setEgg(one)}>{t('change')}</Action>
                                </div>
                            )}
                        </li>
                    ))}
                </ul>
            )}
            {data && <Pager page={data.page} pages={data.pages} onPage={setPage} />}
            {egg && (
                <Dialog open title={egg.name} onClose={() => !busy && setEgg(null)}>
                    <div dir={dir} className='staffx-form'>
                        <TextField label={t('servers.name')} value={egg.name} onChange={(name) => setEgg({ ...egg, name })} />
                        <TextField label={t('servers.description')} max={1000} value={egg.description ?? ''} onChange={(description) => setEgg({ ...egg, description })} />
                        <p className='staffx-help'>{t('eggs.note')}</p>
                    </div>
                    <Dialog.Footer>
                        <Button.Text disabled={busy} onClick={() => setEgg(null)}>
                            {t('cancel')}
                        </Button.Text>
                        <Button disabled={!egg.name.trim()} isLoading={busy} onClick={() => void run(() => http.put(`/api/admin/eggs/${egg.id}`, { name: egg.name.trim(), description: egg.description }), 'saved', () => setEgg(null))}>
                            {t('save')}
                        </Button>
                    </Dialog.Footer>
                </Dialog>
            )}
        </Card>
    );
}

interface General {
    'app:name': string;
    'app:locale': string;
    'pterodactyl:client_features:avatars:enabled': boolean;
}

export function Settings({ role, look }: Props) {
    const { t, locale } = useWords();
    const { busy, run } = useRun();
    const { data, error, refetch } = useQuery({ queryKey: ['staff', 'settings'], queryFn: async () => (await http.get<{ general: General }>('/api/admin/settings')).data.general });
    const [name, setName] = useState<string | null>(null);
    const [avatars, setAvatars] = useState<boolean | null>(null);
    const change = !look && role.rights.includes('settings.change');
    const pictures = avatars ?? Boolean(data?.['pterodactyl:client_features:avatars:enabled']);
    const title = name ?? data?.['app:name'] ?? '';
    return (
        <Card title={t('part.settings')}>
            {!data ? (
                <Pending error={error} again={() => void refetch()} />
            ) : (
                <div className='staffx-form'>
                    {change ? (
                        <>
                            <TextField label={t('settings.name')} value={title} onChange={setName} />
                            <Switch label={t('settings.avatars')} checked={pictures} onChange={setAvatars} />
                        </>
                    ) : (
                        <dl className='staffx-pairs'>
                            <div>
                                <dt>{t('settings.name')}</dt>
                                <dd>
                                    <bdi>{title}</bdi>
                                </dd>
                            </div>
                            <div>
                                <dt>{t('settings.avatars')}</dt>
                                <dd>{t(pictures ? 'yes' : 'no')}</dd>
                            </div>
                            <div>
                                <dt>{t('settings.language')}</dt>
                                <dd>{new Intl.DisplayNames([locale], { type: 'language' }).of(data['app:locale'].replace('_', '-'))}</dd>
                            </div>
                        </dl>
                    )}
                    <p className='staffx-help'>{t('settings.note')}</p>
                    {change && (
                        <div>
                            <Button disabled={!title.trim() || (name === null && avatars === null)} isLoading={busy} onClick={() => void run(() => http.put('/api/admin/settings/general', { branding: { name: title.trim() }, misc: { user_avatars_enabled: pictures ? 'true' : 'false' } }), 'saved', () => (setName(null), setAvatars(null)))}>
                                {t('save')}
                            </Button>
                        </div>
                    )}
                </div>
            )}
        </Card>
    );
}

export function Extensions(_: Props) {
    const { t } = useWords();
    const { data, error, refetch } = useQuery({ queryKey: ['staff', 'extensions'], queryFn: () => list<{ id: string; name: string; version: string; description: string | null; enabled: boolean }>('extensions', {}) });
    return (
        <Card title={t('part.extensions')}>
            {!data ? (
                <Pending error={error} again={() => void refetch()} />
            ) : data.rows.length === 0 ? (
                <Empty>{t('extensions.empty')}</Empty>
            ) : (
                <ul className='staffx-rows'>
                    {data.rows.map((one) => (
                        <li key={one.id}>
                            <div className='staffx-main'>
                                <strong>
                                    <bdi>{one.name}</bdi> <bdi className='staffx-soft'>{one.version}</bdi>
                                </strong>
                                {one.description && <span className='staffx-soft staffx-short'>{one.description}</span>}
                            </div>
                            <span className='staffx-soft staffx-state'>
                                <Dot color={one.enabled ? 'success' : 'muted'} /> {t(one.enabled ? 'extensions.on' : 'extensions.off')}
                            </span>
                        </li>
                    ))}
                </ul>
            )}
        </Card>
    );
}
