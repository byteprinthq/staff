import { Card, PageContentBlock, PageHeading, RouterLinkButton } from '@pterodactyl/sdk';
import { useQuery } from '@tanstack/react-query';
import { useState } from 'react';
import { meQuery, type Role } from '../api';
import { Pending, RoleName, Tabs, Where } from '../parts';
import { exactly, useWords } from '../words';
import { Log } from './Log';
import { Eggs, Extensions, Settings } from './More';
import { Nodes } from './Nodes';
import { People } from './People';
import { Servers } from './Servers';

const parts = { servers: Servers, people: People, nodes: Nodes, eggs: Eggs, settings: Settings, extensions: Extensions, activity: Log };
type Part = keyof typeof parts;

export default function Desk() {
    const words = useWords();
    const { t, dir, locale } = words;
    const { data, error, refetch } = useQuery(meQuery);
    const [chosen, setChosen] = useState<Part | null>(null);
    const role = data?.role;
    const open = (Object.keys(parts) as Part[]).filter((part) => role?.rights.includes(`${part}.see`));
    const part = chosen && open.includes(chosen) ? chosen : open[0];
    const Shown = part && parts[part];
    return (
        <PageContentBlock title={t('title') || 'Staff'} className='staffx-page'>
            <div dir={dir}>
                {!words.ready || !data ? (
                    <Card>
                        <Pending
                            error={error ?? (words.failed ? new Error() : null)}
                            again={() => {
                                words.again();
                                void refetch();
                            }}
                        />
                    </Card>
                ) : (
                    <>
                        <PageHeading title={t('title')} description={t('desk.about')} />
                        {!role ? (
                            <Card>
                                <p>{t(data.look ? 'look.gone' : 'desk.none')}</p>
                            </Card>
                        ) : (
                            <div className='staffx-stack'>
                                <div className='staffx-mine'>
                                    <span className='staffx-soft'>{t('desk.role')}</span>
                                    <RoleName name={role.name} color={role.color} />
                                    {!role.soon && <span className='staffx-soft'>{role.until ? t('desk.until', { date: exactly(role.until, locale) }) : t('desk.never')}</span>}
                                </div>
                                <Allows role={role} />
                                {role.until && role.soon && (
                                    <p role='status' className='staffx-note'>
                                        {t('desk.soon', { date: exactly(role.until, locale) })}
                                    </p>
                                )}
                                {role.twofactor ? (
                                    <Card>
                                        <div className='staffx-problem'>
                                            <p>{t('desk.twofactor')}</p>
                                            <RouterLinkButton to='/account'>{t('desk.twofactor_go')}</RouterLinkButton>
                                        </div>
                                    </Card>
                                ) : (
                                    <>
                                        {open.length > 1 && part && <Tabs label={t('desk.parts')} value={part} onChange={setChosen} choices={open.map((one) => ({ value: one, label: t(`part.${one}`) }))} />}
                                        {Shown && <Shown key={part} role={role} look={data.look} />}
                                    </>
                                )}
                            </div>
                        )}
                    </>
                )}
            </div>
        </PageContentBlock>
    );
}

/** Everything the role allows, in the words of the page where an administrator chose it. */
function Allows({ role }: { role: Role }) {
    const { t } = useWords();
    const groups = [...new Set(role.rights.map((right) => right.split('.')[0]))];
    return (
        <details className='staffx-allows'>
            <summary>{t('desk.allows')}</summary>
            <dl>
                <div>
                    <dt>{t('admin.where')}</dt>
                    <dd className='staffx-places'>
                        <Where limited={role.limited} admins={role.admins} places={Object.fromEntries(Object.entries(role.places).map(([kind, names]) => [kind, Object.values(names)]))} />
                        <span>{t('admin.reach', { count: role.servers })}</span>
                    </dd>
                </div>
                <div>
                    <dt>{t('admin.keys')}</dt>
                    <dd>{t(role.keys ? 'yes' : 'no')}</dd>
                </div>
                {groups.map((group) => (
                    <div key={group}>
                        <dt>{t(`group.${group}`)}</dt>
                        <dd>
                            {role.rights
                                .filter((right) => right.startsWith(`${group}.`))
                                .map((right) => (
                                    <span key={right}>{t(`rights.${right}.name`)}</span>
                                ))}
                        </dd>
                    </div>
                ))}
            </dl>
        </details>
    );
}
