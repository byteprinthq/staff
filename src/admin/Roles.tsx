import { Button, Card, Dialog, http } from '@pterodactyl/sdk';
import { useEffect, useRef, useState } from 'react';
import { Action, Ask, RoleName, useRun, Where } from '../parts';
import { useWords } from '../words';
import { base, type FullRole, placesOf, type Setup } from './api';
import { Edit } from './Edit';
import { useStep } from '../step';

/** Chosen places are where a new role starts. "Everywhere" is a decision, not a default. */
const start = { only: true, admins: false, nodes: [], eggs: [], owners: [], servers: [] };

export function Roles({ setup }: { setup: Setup }) {
    const { t, dir, locale } = useWords();
    const { busy, run } = useRun();
    const [edit, setEdit] = useStep<FullRole | null>(null, (role) => (role ? String(role.id ?? 'new') : ''), (name) => setup.roles.find((role) => String(role.id) === name), 'role');
    const [adding, setAdding] = useState(false);
    const [gone, setGone] = useState<(FullRole & { id: number }) | null>(null);
    const from = useRef<number | null | undefined>(undefined);
    useEffect(() => {
        if (edit) {
            from.current = edit.id;
        } else if (from.current !== undefined) {
            // Back in the list, the keyboard goes on where it left.
            (document.querySelector<HTMLElement>(`.staffx-page [data-role='${from.current}'] .staffx-action:last-child`) ?? document.querySelector<HTMLElement>('.staffx-new'))?.focus();
            from.current = undefined;
        }
    }, [edit]);
    if (edit) return <Edit key={edit.id} role={edit} setup={setup} onClose={() => setEdit(null)} />;

    const fresh = (name: string, color: string, rights: string[]) => {
        setAdding(false);
        setEdit({ id: null, name, color, rights, limits: start, keys: false, servers: 0 });
    };
    const ready = (
        <ul dir={dir} className='staffx-rows staffx-ready'>
            {Object.entries(setup.ready).map(([id, one]) => (
                <li key={id}>
                    <div className='staffx-main'>
                        <strong>
                            <RoleName name={t(`ready.${id}`)} color={one.color} />
                        </strong>
                        <span className='staffx-soft'>{t(`ready.${id}_help`)}</span>
                        <span className='staffx-holds'>{new Intl.ListFormat(locale, { type: 'unit' }).format(one.rights.map((right) => t(`rights.${right}.name`)))}</span>
                    </div>
                    <Button isSecondary size='small' onClick={() => fresh(t(`ready.${id}`), one.color, one.rights)}>
                        {t('members.pick')}
                    </Button>
                </li>
            ))}
        </ul>
    );
    const lookAs = (id: number) =>
        void run(async () => {
            await http.post(`${base}/roles/${id}/look`);
            window.location.assign('/account/staff');
        });
    return (
        <Card title={t(setup.roles.length ? 'admin.roles' : 'admin.no_roles')} actions={<Button className='staffx-new' onClick={() => (setup.roles.length ? setAdding(true) : fresh('', 'accent', []))}>{t(setup.roles.length ? 'admin.new_role' : 'admin.empty_role')}</Button>}>
            {setup.roles.length === 0 ? (
                <>
                    <p className='staffx-soft'>{t('admin.no_roles_text')}</p>
                    {ready}
                </>
            ) : (
                <ul className='staffx-rows'>
                    {setup.roles.map((role) => (
                        <li key={role.id} data-role={role.id}>
                            <div className='staffx-main'>
                                <strong>
                                    <RoleName name={role.name} color={role.color} />
                                </strong>
                                <span className='staffx-facts'>
                                    <span>{t('admin.people', { count: setup.members.filter((one) => one.role === role.id).length })}</span>
                                    <Where limited={role.limits.only} admins={role.limits.admins} places={placesOf(role, setup, t)} />
                                    <span>{t('admin.reach', { count: role.servers })}</span>
                                </span>
                            </div>
                            <div className='staffx-actions'>
                                <Action danger onClick={() => setGone(role)}>
                                    {t('delete')}
                                </Action>
                                <Action onClick={() => lookAs(role.id)}>{t('look.start')}</Action>
                                <Action onClick={() => setEdit(role)}>{t('change')}</Action>
                            </div>
                        </li>
                    ))}
                </ul>
            )}
            <p className='staffx-help staffx-end'>{t('admin.removal')}</p>
            {adding && (
                <Dialog open title={t('admin.take')} onClose={() => setAdding(false)}>
                    {ready}
                    <Dialog.Footer>
                        <Button.Text onClick={() => setAdding(false)}>{t('cancel')}</Button.Text>
                        <Button isSecondary onClick={() => fresh('', 'accent', [])}>
                            {t('admin.empty_role')}
                        </Button>
                    </Dialog.Footer>
                </Dialog>
            )}
            {gone && (
                <Ask title={t('admin.delete_ask', { name: gone.name })} confirm={t('delete')} busy={busy} onClose={() => setGone(null)} onYes={() => void run(() => http.delete(`${base}/roles/${gone.id}`), undefined, () => setGone(null))}>
                    {t('admin.delete_text')}
                </Ask>
            )}
        </Card>
    );
}
