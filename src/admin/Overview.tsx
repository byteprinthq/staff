import { Card } from '@pterodactyl/sdk';
import { Fragment } from 'react';
import { Empty, RoleName, Where } from '../parts';
import { exactly, useWords } from '../words';
import { groups, placesOf, type Setup } from './api';

/** Rights down, roles across, and below each role the people who have it. */
export function Overview({ setup }: { setup: Setup }) {
    const { t, locale } = useWords();
    if (setup.roles.length === 0)
        return (
            <Card title={t('admin.overview')}>
                <Empty>{t('admin.no_roles')}</Empty>
            </Card>
        );
    return (
        <Card title={t('admin.overview')}>
            <div className='staffx-table' tabIndex={0} role='region' aria-label={t('admin.overview')}>
                <table>
                    <thead>
                        <tr>
                            <td />
                            {setup.roles.map((role) => (
                                <th key={role.id} scope='col'>
                                    <RoleName name={role.name} color={role.color} />
                                </th>
                            ))}
                        </tr>
                    </thead>
                    <tbody>
                        <tr>
                            <th scope='row'>{t('admin.members')}</th>
                            {setup.roles.map((role) => (
                                <td key={role.id} className='staffx-names'>
                                    {setup.members
                                        .filter((one) => one.role === role.id)
                                        .map((one) => (
                                            <span key={one.id}>
                                                <bdi>{one.username}</bdi>
                                                <span className='staffx-help'>{one.until ? t('members.until', { date: exactly(one.until, locale) }) : t('desk.never')}</span>
                                            </span>
                                        ))}
                                </td>
                            ))}
                        </tr>
                        <tr>
                            <th scope='row'>{t('admin.where')}</th>
                            {setup.roles.map((role) => (
                                <td key={role.id} className='staffx-names staffx-places'>
                                    <Where limited={role.limits.only} admins={role.limits.admins} places={placesOf(role, setup, t)} />
                                    <span className='staffx-help'>{t('admin.reach', { count: role.servers })}</span>
                                </td>
                            ))}
                        </tr>
                        {(['admins', 'keys'] as const).map((what) => (
                            <tr key={what}>
                                <th scope='row'>{t(`admin.${what}`)}</th>
                                {setup.roles.map((role) => {
                                    const on = what === 'keys' ? role.keys : role.limits.admins;
                                    return (
                                        <td key={role.id} data-may={on ? '' : undefined}>
                                            {t(on ? 'yes' : 'no')}
                                        </td>
                                    );
                                })}
                            </tr>
                        ))}
                        {groups(setup.rights).map(([group, rights]) => (
                            <Fragment key={group}>
                                <tr className='staffx-between'>
                                    <th scope='rowgroup' colSpan={setup.roles.length + 1}>
                                        {t(`group.${group}`)}
                                    </th>
                                </tr>
                                {rights.map((right) => (
                                    <tr key={right}>
                                        <th scope='row'>{t(`rights.${right}.name`)}</th>
                                        {setup.roles.map((role) => (
                                            <td key={role.id} data-may={role.rights.includes(right) ? '' : undefined}>
                                                {t(role.rights.includes(right) ? 'yes' : 'no')}
                                            </td>
                                        ))}
                                    </tr>
                                ))}
                            </Fragment>
                        ))}
                    </tbody>
                </table>
            </div>
        </Card>
    );
}
