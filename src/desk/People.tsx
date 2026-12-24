import { Button, Card, Dialog, http } from '@pterodactyl/sdk';
import { keepPreviousData, useQuery } from '@tanstack/react-query';
import { useState } from 'react';
import { list, own, type Person, type Role } from '../api';
import { Action, Ask, Empty, Pager, Pending, Search, TextField, useRun } from '../parts';
import { useWords } from '../words';

export function People({ role, look }: { role: Role; look: boolean }) {
    const { t, dir } = useWords();
    const [q, setQ] = useState('');
    const [page, setPage] = useState(1);
    const [names, setNames] = useState<Person | null>(null);
    const [asking, setAsking] = useState<{ what: 'password' | 'twofactor'; who: Person } | null>(null);
    const { busy, run } = useRun();
    const { data, error, refetch } = useQuery({ queryKey: ['staff', 'people', q, page], queryFn: () => list<Person>('users', { page, per_page: 20, sort: 'username', 'filter[search]': q || undefined }), placeholderData: keepPreviousData });
    const { data: team } = useQuery({ queryKey: ['staff', 'colleagues'], queryFn: async () => (await http.get<{ ids: number[] }>(`${own}/colleagues`)).data.ids });
    const may = (right: string) => !look && role.rights.includes(right);
    const ask = asking && {
        go: () => (asking.what === 'password' ? http.post(`${own}/people/${asking.who.id}/password`) : http.post(`/api/admin/users/${asking.who.id}/disable-2fa`)),
    };
    return (
        <Card title={t('part.people')}>
            <Search
                label={t('people.search')}
                onSearch={(text) => {
                    setQ(text);
                    setPage(1);
                }}
            />
            {!data ? (
                <Pending error={error} again={() => void refetch()} />
            ) : data.rows.length === 0 ? (
                <Empty>{t(q ? 'nothing' : 'people.empty')}</Empty>
            ) : (
                <ul className='staffx-rows'>
                    {data.rows.map((one) => {
                        const closed = one.root_admin || !team || team.includes(one.id);
                        return (
                            <li key={one.id}>
                                <div className='staffx-main'>
                                    <strong>
                                        <bdi>{one.username}</bdi>
                                    </strong>
                                    <span className='staffx-facts'>
                                        <bdi>{`${one.first_name} ${one.last_name}`.trim()}</bdi>
                                        <bdi>{one.email}</bdi>
                                        {!one.root_admin && <span>{t('people.servers', { count: one.servers_count })}</span>}
                                        <span>{t(one['2fa'] ? 'people.twofactor_on' : 'people.twofactor_none')}</span>
                                    </span>
                                </div>
                                {role.people && !role.people.includes(one.id) && !closed ? null : closed ? (
                                    <span className='staffx-soft'>{one.root_admin ? t('people.admin') : team ? t('people.colleague') : ''}</span>
                                ) : (
                                    <div className='staffx-actions'>
                                        {may('people.twofactor') && one['2fa'] && <Action onClick={() => setAsking({ what: 'twofactor', who: one })}>{t('people.twofactor')}</Action>}
                                        {may('people.password') && <Action onClick={() => setAsking({ what: 'password', who: one })}>{t('people.password')}</Action>}
                                        {may('people.change') && <Action onClick={() => setNames(one)}>{t('change')}</Action>}
                                    </div>
                                )}
                            </li>
                        );
                    })}
                </ul>
            )}
            {data && <Pager page={data.page} pages={data.pages} onPage={setPage} />}
            {asking && ask && (
                <Ask title={t(`people.${asking.what}_ask`, { name: asking.who.username })} confirm={t(`people.${asking.what}_go`)} busy={busy} onClose={() => setAsking(null)} onYes={() => void run(ask.go, `people.${asking.what}_done`, () => setAsking(null))}>
                    {t(`people.${asking.what}_text`)}
                </Ask>
            )}
            {names && (
                <Dialog open title={names.username} onClose={() => !busy && setNames(null)}>
                    <div dir={dir} className='staffx-form'>
                        <TextField label={t('people.first')} value={names.first_name} onChange={(first_name) => setNames({ ...names, first_name })} />
                        <TextField label={t('people.last')} value={names.last_name} onChange={(last_name) => setNames({ ...names, last_name })} />
                    </div>
                    <Dialog.Footer>
                        <Button.Text disabled={busy} onClick={() => setNames(null)}>
                            {t('cancel')}
                        </Button.Text>
                        <Button disabled={!names.first_name.trim() || !names.last_name.trim()} isLoading={busy} onClick={() => void run(() => http.put(`/api/admin/users/${names.id}`, { name_first: names.first_name.trim(), name_last: names.last_name.trim() }), 'saved', () => setNames(null))}>
                            {t('save')}
                        </Button>
                    </Dialog.Footer>
                </Dialog>
            )}
        </Card>
    );
}
