import { Button, Card, Dialog, http, Input, Select } from '@pterodactyl/sdk';
import { useQuery } from '@tanstack/react-query';
import { useId, useState } from 'react';
import { Action, Ask, Empty, Field, Pending, RoleName, Search, useRun } from '../parts';
import { exactly, useWords } from '../words';
import { base, find, type Member, type Setup } from './api';

type End = 'never' | 'day' | 'week' | 'month' | 'date';
const days: Partial<Record<End, number>> = { day: 1, week: 7, month: 30 };

/** What a field for date and time wants: the time of this place, without a zone. */
const local = (at: Date) => new Date(at.getTime() - at.getTimezoneOffset() * 60_000).toISOString().slice(0, 16);

export function Members({ setup }: { setup: Setup }) {
    const { t, locale } = useWords();
    const { busy, run } = useRun();
    const [adding, setAdding] = useState(false);
    const [one, setOne] = useState<Pick<Member, 'id' | 'username' | 'until'> & { role: number | null } | null>(null);
    const [gone, setGone] = useState<Member | null>(null);
    const role = (id: number) => setup.roles.find((some) => some.id === id);
    return (
        <Card title={t('admin.members')} actions={setup.roles.length ? <Button onClick={() => setAdding(true)}>{t('members.add')}</Button> : undefined}>
            {setup.members.length === 0 ? (
                <Empty>{t(setup.roles.length ? 'members.empty' : 'members.empty_first')}</Empty>
            ) : (
                <ul className='staffx-rows'>
                    {setup.members.map((some) => {
                        const has = role(some.role);
                        return (
                            <li key={some.id}>
                                <div className='staffx-main'>
                                    <strong>
                                        <bdi>{some.username}</bdi>
                                    </strong>
                                    <span className='staffx-facts'>
                                        {has && <RoleName name={has.name} color={has.color} />}
                                        <bdi>{some.email}</bdi>
                                        {some.until && <span>{t('members.until', { date: exactly(some.until, locale) })}</span>}
                                        {some.root ? <span>{t('members.root')}</span> : !some.twofactor && <span className={setup.twofactor ? 'staffx-wrong' : undefined}>{t(setup.twofactor ? 'members.blocked' : 'members.no_twofactor')}</span>}
                                    </span>
                                </div>
                                <div className='staffx-actions'>
                                    <Action danger onClick={() => setGone(some)}>
                                        {t('members.take')}
                                    </Action>
                                    <Action onClick={() => setOne(some)}>{t('change')}</Action>
                                </div>
                            </li>
                        );
                    })}
                </ul>
            )}
            {adding && !one && <Pick setup={setup} onClose={() => setAdding(false)} onPick={(id, username) => setOne({ id, username, role: setup.roles.length === 1 ? (setup.roles[0]?.id ?? null) : null, until: null })} />}
            {one && (
                <Give
                    key={one.id}
                    one={one}
                    setup={setup}
                    onClose={() => {
                        setOne(null);
                        setAdding(false);
                    }}
                />
            )}
            {gone && (
                <Ask title={t('members.ask', { name: gone.username })} confirm={t('members.take')} busy={busy} onClose={() => setGone(null)} onYes={() => void run(() => http.delete(`${base}/members/${gone.id}`), 'members.taken', () => setGone(null))}>
                    {t('members.ask_text')}
                </Ask>
            )}
        </Card>
    );
}

function Pick({ setup, onPick, onClose }: { setup: Setup; onPick: (id: number, name: string) => void; onClose: () => void }) {
    const { t, dir } = useWords();
    const [q, setQ] = useState('');
    const { data, error, refetch } = useQuery({ queryKey: ['staff', 'find', 'owners', q], queryFn: () => find('owners', q) });
    return (
        <Dialog open title={t('members.add')} onClose={onClose}>
            <div dir={dir} className='staffx-form'>
                <Search label={t('members.find')} onSearch={setQ} />
                {!data ? (
                    <Pending error={error} again={() => void refetch()} />
                ) : data.length === 0 ? (
                    <Empty>{t('nothing')}</Empty>
                ) : (
                    <ul className='staffx-rows'>
                        {data.map((some) => (
                            <li key={some.id}>
                                <div className='staffx-main'>
                                    <strong>
                                        <bdi>{some.name}</bdi>
                                    </strong>
                                    <bdi className='staffx-soft'>{some.more}</bdi>
                                </div>
                                {some.root || setup.members.some((member) => member.id === some.id) ? (
                                    <span className='staffx-soft'>{t(some.root ? 'members.is_admin' : 'members.has_role')}</span>
                                ) : (
                                    <Button isSecondary size='small' onClick={() => onPick(some.id, some.name)}>
                                        {t('members.pick')}
                                    </Button>
                                )}
                            </li>
                        ))}
                    </ul>
                )}
            </div>
        </Dialog>
    );
}

function Give({ one, setup, onClose }: { one: { id: number; username: string; role: number | null; until: string | null }; setup: Setup; onClose: () => void }) {
    const { t, dir } = useWords();
    const { busy, run } = useRun();
    const id = useId();
    const [role, setRole] = useState(one.role);
    const [end, setEnd] = useState<End>(one.until ? 'date' : 'never');
    const [date, setDate] = useState(() => local(one.until ? new Date(one.until) : new Date(Date.now() + 7 * 86_400_000)));
    const ends = Object.keys({ never: 0, day: 0, week: 0, month: 0, date: 0 }) as End[];
    const past = end === 'date' && !(new Date(date).getTime() > Date.now());
    const until = () => (end === 'never' ? null : end === 'date' ? new Date(date).toISOString() : new Date(Date.now() + (days[end] ?? 1) * 86_400_000).toISOString());
    return (
        <Dialog open title={one.username} onClose={() => !busy && onClose()}>
            <div dir={dir} className='staffx-form'>
                <Field id={`${id}-role`} label={t('members.role')}>
                    <Select id={`${id}-role`} value={role} placeholder={t('servers.choose')} searchPlaceholder={t('search')} emptyMessage={t('nothing')} onChange={(value) => setRole(Number(value))} options={setup.roles.map((some) => ({ value: some.id, label: some.name }))} />
                </Field>
                <Field id={`${id}-end`} label={t('members.ends')}>
                    <Select id={`${id}-end`} value={end} searchPlaceholder={t('search')} emptyMessage={t('nothing')} onChange={(value) => setEnd(value as End)} options={ends.map((some) => ({ value: some, label: t(`members.ends_${some}`) }))} />
                </Field>
                {end === 'date' && (
                    <Field id={`${id}-date`} label={t('members.date')}>
                        <Input id={`${id}-date`} type='datetime-local' min={local(new Date())} value={date} onChange={(event) => setDate(event.currentTarget.value)} />
                    </Field>
                )}
            </div>
            <Dialog.Footer>
                <Button.Text disabled={busy} onClick={onClose}>
                    {t('cancel')}
                </Button.Text>
                <Button disabled={role === null || past} isLoading={busy} onClick={() => void run(() => http.put(`${base}/members/${one.id}`, { role, until: until() }), 'members.given', onClose)}>
                    {t('save')}
                </Button>
            </Dialog.Footer>
        </Dialog>
    );
}
