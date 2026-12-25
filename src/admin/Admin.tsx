import { Card, PageContentBlock, PageHeading } from '@pterodactyl/sdk';
import { useQuery } from '@tanstack/react-query';
import { Pending, Tabs } from '../parts';
import { useWords } from '../words';
import { setupQuery } from './api';
import { Members } from './Members';
import { Overview } from './Overview';
import { Roles } from './Roles';
import { Trail } from './Trail';
import { useAddress } from '../step';

const parts = ['roles', 'members', 'overview', 'trail'] as const;

export default function Admin() {
    const words = useWords();
    const { t, dir } = words;
    const { data, error, refetch } = useQuery(setupQuery);
    const [asked, setPart] = useAddress('tab', 'role');
    const part = parts.find((one) => one === asked) ?? 'roles';
    return (
        <PageContentBlock title={t('title') || 'Staff'} className='staffx-page'>
            <div dir={dir}>
                <PageHeading title={t('title')} description={t('admin.about')} />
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
                    <div className='staffx-stack'>
                        <Tabs label={t('admin.parts')} value={part} onChange={setPart} choices={parts.map((one) => ({ value: one, label: t(`admin.${one}`) }))} />
                        {part === 'roles' && <Roles setup={data} />}
                        {part === 'members' && <Members setup={data} />}
                        {part === 'overview' && <Overview setup={data} />}
                        {part === 'trail' && <Trail setup={data} />}
                    </div>
                )}
            </div>
        </PageContentBlock>
    );
}
