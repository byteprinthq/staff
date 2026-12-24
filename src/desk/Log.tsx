import { Card } from '@pterodactyl/sdk';
import { keepPreviousData, useQuery } from '@tanstack/react-query';
import { useState } from 'react';
import { list, type Role } from '../api';
import { Empty, Pager, Pending, When } from '../parts';
import { useWords } from '../words';

interface Entry {
    id: string;
    event: string;
    description: string | null;
    is_api: boolean;
    timestamp: string;
    role: string | null;
    relationships?: { actor?: { username?: string } };
}

export function Log(_: { role: Role; look: boolean }) {
    const { t } = useWords();
    const [page, setPage] = useState(1);
    const { data, error, refetch } = useQuery({ queryKey: ['staff', 'activity', page], queryFn: () => list<Entry>('activity', { page, per_page: 30, include: 'actor' }), placeholderData: keepPreviousData });
    return (
        <Card title={t('part.activity')}>
            {!data ? (
                <Pending error={error} again={() => void refetch()} />
            ) : data.rows.length === 0 ? (
                <Empty>{t('activity.empty')}</Empty>
            ) : (
                <ul className='staffx-rows'>
                    {data.rows.map((one) => (
                        <li key={one.id}>
                            <div className='staffx-main'>
                                <span>
                                    <strong>
                                        <bdi>{one.relationships?.actor?.username ?? t('activity.nobody')}</bdi>
                                    </strong>{' '}
                                    {one.description ?? <bdi className='staffx-code'>{one.event}</bdi>}
                                </span>
                                <span className='staffx-facts'>
                                    {one.role && <span>{t('activity.as', { role: one.role })}</span>}
                                    {one.is_api && <span>{t('activity.api')}</span>}
                                </span>
                            </div>
                            <When at={one.timestamp} />
                        </li>
                    ))}
                </ul>
            )}
            {data && <Pager page={data.page} pages={data.pages} onPage={setPage} />}
        </Card>
    );
}
