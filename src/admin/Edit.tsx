import { Button, Card, Checkbox, http, Select, Switch, useNavigationBlocker } from '@pterodactyl/sdk';
import { useQuery } from '@tanstack/react-query';
import { useEffect, useId, useRef, useState } from 'react';
import { Ask, Dot, Field, TextField, useRun } from '../parts';
import { useWords } from '../words';
import { base, find, type FullRole, groups, type Kind, kinds, type Setup, toggle } from './api';
import { freely, letGo, sure } from '../step';

export function Edit({ role, setup, onClose }: { role: FullRole; setup: Setup; onClose: () => void }) {
    const { t, locale } = useWords();
    const { busy, run } = useRun();
    const id = useId();
    const [now, setNow] = useState(role);
    const [tried, setTried] = useState(false);
    const set = (some: Partial<FullRole>) => setNow({ ...now, ...some });
    const limit = (some: Partial<FullRole['limits']>) => set({ limits: { ...now.limits, ...some } });
    const dirty = JSON.stringify(now) !== JSON.stringify(role);
    useNavigationBlocker(() => dirty && !busy && !freely(), { confirm: sure(t('admin.unsaved')) });
    const nowhere = now.limits.only && kinds.every((kind) => now.limits[kind].length === 0);
    const wrong = now.name.trim() === '' || now.rights.length === 0 || nowhere;
    const heavy = now.limits.only ? [] : setup.heavy.filter((right) => now.rights.includes(right));
    const [asking, setAsking] = useState(false);
    const save = (sure = false) => {
        setTried(true);
        if (wrong) return;
        if (heavy.length && !sure) return setAsking(true);
        const { name, color, rights, keys } = now;
        // What is chosen but switched off is not kept: a list nobody sees would only surprise.
        const limits = now.limits.only ? now.limits : { ...now.limits, nodes: [], eggs: [], owners: [], servers: [] };
        const body = { name: name.trim(), color, rights, keys, limits };
        void run(() => (role.id === null ? http.post(`${base}/roles`, body) : http.put(`${base}/roles/${role.id}`, body)), 'saved', () => (letGo(), onClose())).finally(() => setAsking(false));
    };
    const form = useRef<HTMLDivElement>(null);
    useEffect(() => {
        // The dialog this may come from gives the focus back to a button that is gone by now.
        const land = () => form.current?.querySelector('input')?.focus();
        land();
        const later = setTimeout(() => document.activeElement === document.body && land(), 300);
        return () => clearTimeout(later);
    }, []);
    return (
        <Card
            title={role.id === null ? t('admin.new_role') : role.name}
            actions={
                <Button isSecondary disabled={busy} onClick={onClose}>
                    {t('back')}
                </Button>
            }
        >
            <div ref={form} className='staffx-edit'>
                <TextField label={t('admin.name')} value={now.name} max={60} onChange={(name) => set({ name })} />
                <div role='radiogroup' aria-label={t('admin.color')} className='staffx-colors'>
                    {setup.colors.map((color) => (
                        <button key={color} type='button' role='radio' aria-checked={now.color === color} className='staffx-tab' onClick={() => set({ color })}>
                            <Dot color={color} /> {t(`color.${color}`)}
                        </button>
                    ))}
                </div>
                <section className='staffx-stack'>
                    <h3>{t('admin.rights')}</h3>
                    {tried && now.rights.length === 0 && (
                        <p role='alert' className='staffx-wrong'>
                            {t('admin.rights_none')}
                        </p>
                    )}
                    <div className='staffx-groups'>
                        {groups(setup.rights).map(([group, rights]) => {
                            const all = rights.every((right) => now.rights.includes(right));
                            return (
                                <fieldset key={group} className='staffx-group'>
                                    <legend>{t(`group.${group}`)}</legend>
                                    {rights.length > 1 && (
                                        <button type='button' className='staffx-action staffx-all' onClick={() => set({ rights: rights.reduce((chosen, right) => toggle(setup.rights, chosen, right, !all), now.rights) })}>
                                            {t(all ? 'admin.none_of' : 'admin.all_of')}
                                        </button>
                                    )}
                                    {rights.map((right) => (
                                        <label key={right} htmlFor={`${id}-${right}`} className='staffx-right' data-on={now.rights.includes(right) ? '' : undefined}>
                                            <Checkbox id={`${id}-${right}`} checked={now.rights.includes(right)} onChange={(on) => set({ rights: toggle(setup.rights, now.rights, right, on) })} />
                                            <span>
                                                {t(`rights.${right}.name`)}
                                                <span className='staffx-help'>{t(`rights.${right}.help`)}</span>
                                            </span>
                                        </label>
                                    ))}
                                </fieldset>
                            );
                        })}
                    </div>
                </section>
                <section className='staffx-stack'>
                    <h3>{t('admin.where')}</h3>
                    <div role='radiogroup' aria-label={t('admin.where')} className='staffx-tabs'>
                        {[false, true].map((only) => (
                            <button key={String(only)} type='button' role='radio' aria-checked={now.limits.only === only} className='staffx-tab' onClick={() => limit({ only })}>
                                {t(only ? 'admin.where_only' : 'admin.where_all')}
                            </button>
                        ))}
                    </div>
                    {now.limits.only && (
                        <>
                            <p className={tried && nowhere ? 'staffx-wrong' : 'staffx-help'} role={tried && nowhere ? 'alert' : undefined}>
                                {t(tried && nowhere ? 'admin.where_empty' : 'admin.where_help')}
                            </p>
                            <div className='staffx-pairs'>
                                {kinds.map((kind) => (
                                    <Places key={kind} kind={kind} names={setup.names[kind]} value={now.limits[kind]} onChange={(ids) => limit({ [kind]: ids })} />
                                ))}
                            </div>
                        </>
                    )}
                    <Switch label={t('admin.admins')} description={t('admin.admins_help')} checked={now.limits.admins} onChange={(admins) => limit({ admins })} />
                    <Switch label={t('admin.keys')} description={t('admin.keys_help')} checked={now.keys} onChange={(keys) => set({ keys })} />
                </section>
            </div>
            <div className='staffx-foot'>
                <Button.Text disabled={busy} onClick={onClose}>
                    {t('cancel')}
                </Button.Text>
                <Button isLoading={busy} onClick={() => save()}>
                    {t('save')}
                </Button>
            </div>
            {asking && (
                <Ask title={t('admin.heavy_ask')} confirm={t('save')} busy={busy} onClose={() => setAsking(false)} onYes={() => save(true)}>
                    {t('admin.heavy_text', { count: setup.everywhere[now.limits.admins ? 1 : 0], what: new Intl.ListFormat(locale).format(heavy.map((right) => t(`rights.${right}.name`))) })}
                </Ask>
            )}
        </Card>
    );
}

function Places({ kind, names, value, onChange }: { kind: Kind; names: Record<string, string>; value: number[]; onChange: (ids: number[]) => void }) {
    const { t } = useWords();
    const id = useId();
    const [q, setQ] = useState('');
    const [known, setKnown] = useState(names);
    const { data } = useQuery({ queryKey: ['staff', 'find', kind, q], queryFn: () => find(kind, q), staleTime: 30_000 });
    // The chosen ones stay in the list, whatever is being searched for.
    const options = new Map<number, string>([...value.map((one): [number, string] => [one, known[one] ?? t('limit.deleted', { id: String(one) })]), ...(data ?? []).map((one): [number, string] => [one.id, one.name])]);
    return (
        <Field id={id} label={t(`limit.${kind}`)}>
            <Select
                id={id}
                multiple
                value={value}
                placeholder={t('limit.any')}
                searchPlaceholder={t('search')}
                emptyMessage={t('nothing')}
                onSearchChange={setQ}
                onChange={(ids) => {
                    setKnown({ ...known, ...Object.fromEntries((data ?? []).map((one) => [one.id, one.name])) });
                    onChange(ids.map(Number));
                }}
                options={[...options].map(([one, label]) => ({ value: one, label, textLabel: label }))}
            />
            {value.length > 0 && (
                <ul className='staffx-chosen'>
                    {value.map((one) => (
                        <li key={one}>
                            <bdi>{options.get(one)}</bdi>
                        </li>
                    ))}
                </ul>
            )}
        </Field>
    );
}
