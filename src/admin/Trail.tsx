import { Button, Card, Select } from '@pterodactyl/sdk';
import { keepPreviousData, useQuery } from '@tanstack/react-query';
import { useState } from 'react';
import { Empty, Pending, When } from '../parts';
import { useWords } from '../words';
import { type Setup, trail } from './api';

export function Trail({ setup }: { setup: Setup }) {
    const { t } = useWords();
    const [page, setPage] = useState(1);
    const [person, setPerson] = useState(0);
    const { data, error, refetch } = useQuery({ queryKey: ['staff', 'trail', page, person], queryFn: () => trail(page, person || null), placeholderData: keepPreviousData });
    return (
        <Card title={t('admin.trail')}>
            {setup.members.length > 1 && (
                <div className='staffx-search'>
                    <Select
                        id='staffx-who'
                        value={person}
                        searchPlaceholder={t('search')}
                        emptyMessage={t('nothing')}
                        onChange={(value) => {
                            setPerson(Number(value));
                            setPage(1);
                        }}
                        options={[{ value: 0, label: t('admin.all_of') }, ...setup.members.map((one) => ({ value: one.id, label: one.username }))]}
                    />
                </div>
            )}
            {!data ? (
                <Pending error={error} again={() => void refetch()} />
            ) : data.entries.length === 0 ? (
                <Empty>{t('activity.empty')}</Empty>
            ) : (
                <ul className='staffx-rows'>
                    {data.entries.map((one) => (
                        <li key={one.id}>
                            <div className='staffx-main'>
                                <span>
                                    <strong>
                                        <bdi>{one.who ?? t(one.gone ? 'activity.gone' : 'activity.nobody')}</bdi>
                                    </strong>{' '}
                                    {one.text ?? <bdi className='staffx-code'>{one.event}</bdi>}
                                </span>
                                <span className='staffx-facts'>
                                    <span>{t('activity.as', { role: one.role })}</span>
                                    {one.right && <span>{t(`rights.${one.right}.name`)}</span>}
                                    {one.on.map((name) => (
                                        <bdi key={name}>{name}</bdi>
                                    ))}
                                </span>
                            </div>
                            <When at={one.at} />
                        </li>
                    ))}
                </ul>
            )}
            {data && (page > 1 || data.more) && (
                <nav className='staffx-pager' aria-label={t('pages')}>
                    <Button isSecondary size='small' disabled={page <= 1} onClick={() => setPage(page - 1)}>
                        {t('previous')}
                    </Button>
                    <Button isSecondary size='small' disabled={!data.more} onClick={() => setPage(page + 1)}>
                        {t('next')}
                    </Button>
                </nav>
            )}
        </Card>
    );
}
