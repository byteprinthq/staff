import { Button, Dialog, http, Select } from '@pterodactyl/sdk';
import { useQuery } from '@tanstack/react-query';
import { useId, useState } from 'react';
import { type Address, type Egg, list, type Node, one, type Person } from '../api';
import { Field, TextField, useRun } from '../parts';
import { useWords } from '../words';
import { counts, fields, Numbers } from './Servers';

const start: Record<string, string> = { memory: '2048', swap: '0', disk: '10240', cpu: '100', databases: '0', allocations: '0', backups: '0' };

export function NewServer({ onClose }: { onClose: () => void }) {
    const { t, dir } = useWords();
    const { busy, run } = useRun();
    const id = useId();
    const [name, setName] = useState('');
    const [owner, setOwner] = useState<number | null>(null);
    const [ownerQ, setOwnerQ] = useState('');
    const [egg, setEgg] = useState<number | null>(null);
    const [image, setImage] = useState<string | null>(null);
    const [node, setNode] = useState<number | null>(null);
    const [address, setAddress] = useState<number | null>(null);
    const [values, setValues] = useState<Record<string, string>>({});
    const [now, setNow] = useState(start);
    const people = useQuery({ queryKey: ['staff', 'pick-people', ownerQ], queryFn: () => list<Person>('users', { per_page: 25, 'filter[search]': ownerQ || undefined }) });
    const eggs = useQuery({ queryKey: ['staff', 'pick-eggs'], queryFn: () => list<Egg>('eggs', { per_page: 100, sort: 'name' }) });
    const nodes = useQuery({ queryKey: ['staff', 'pick-nodes'], queryFn: () => list<Node>('nodes', { per_page: 100, sort: 'name' }) });
    const chosen = useQuery({ queryKey: ['staff', 'pick-egg', egg], queryFn: () => one<Egg>(`eggs/${egg}`, { include: 'variables' }), enabled: egg !== null });
    const free = useQuery({ queryKey: ['staff', 'pick-address', node], queryFn: () => list<Address>(`nodes/${node}/allocations/available`, { per_page: 100, sort: 'port' }), enabled: node !== null });
    const images = Object.entries(chosen.data?.docker_images ?? {});
    const free_values = (chosen.data?.relationships?.variables ?? []).filter((one) => one.user_editable);
    const numbers = Object.values(now).every((value) => /^-?\d+$/.test(value));
    const ready = name.trim() !== '' && owner !== null && chosen.data && address !== null && numbers;
    const create = () =>
        run(
            () =>
                http.post('/api/admin/servers', {
                    name: name.trim(),
                    owner_id: owner,
                    egg_id: egg,
                    docker_image: image ?? images[0]?.[1],
                    environment: Object.fromEntries(free_values.map((one) => [one.env_variable, values[one.env_variable] ?? one.default_value ?? ''])),
                    primary_allocation_id: address,
                    io: 500,
                    ...Object.fromEntries(fields.map((field) => [field, Number(now[field])])),
                    ...Object.fromEntries(counts.map((field) => [`${field.slice(0, -1)}_limit`, Number(now[field])])),
                }),
            'servers.created',
            onClose
        );
    const pick = { searchPlaceholder: t('search'), emptyMessage: t('nothing'), placeholder: t('servers.choose') };
    return (
        <Dialog open preventExternalClose title={t('servers.new')} onClose={() => !busy && onClose()}>
            <div dir={dir} className='staffx-form'>
                <TextField label={t('servers.name')} value={name} onChange={setName} />
                <Field id={`${id}-owner`} label={t('servers.owner')}>
                    <Select id={`${id}-owner`} {...pick} value={owner} onSearchChange={setOwnerQ} onChange={(value) => setOwner(Number(value))} options={(people.data?.rows ?? []).filter((one) => !one.root_admin).map((one) => ({ value: one.id, label: one.username }))} />
                </Field>
                <Field id={`${id}-egg`} label={t('servers.egg')}>
                    <Select
                        id={`${id}-egg`}
                        {...pick}
                        value={egg}
                        onChange={(value) => {
                            setEgg(Number(value));
                            setImage(null);
                            setValues({});
                        }}
                        options={(eggs.data?.rows ?? []).map((one) => ({ value: one.id, label: one.name }))}
                    />
                </Field>
                {images.length > 1 && (
                    <Field id={`${id}-image`} label={t('servers.image')}>
                        <Select id={`${id}-image`} {...pick} value={image ?? images[0]?.[1]} onChange={(value) => setImage(String(value))} options={images.map(([label, value]) => ({ value, label }))} />
                    </Field>
                )}
                {free_values.length > 0 && (
                    <fieldset className='staffx-form'>
                        <legend>{t('servers.values')}</legend>
                        {free_values.map((one) => (
                            <TextField key={one.env_variable} label={one.name} help={one.description} value={values[one.env_variable] ?? one.default_value ?? ''} onChange={(value) => setValues({ ...values, [one.env_variable]: value })} />
                        ))}
                    </fieldset>
                )}
                <div className='staffx-pairs'>
                    <Field id={`${id}-node`} label={t('servers.node')}>
                        <Select
                            id={`${id}-node`}
                            {...pick}
                            value={node}
                            onChange={(value) => {
                                setNode(Number(value));
                                setAddress(null);
                            }}
                            options={(nodes.data?.rows ?? []).map((one) => ({ value: one.id, label: one.name }))}
                        />
                    </Field>
                    <Field id={`${id}-address`} label={t('servers.address')} wrong={free.data?.rows.length === 0 ? t('servers.address_none') : undefined}>
                        <Select id={`${id}-address`} {...pick} disabled={node === null} value={address} onChange={(value) => setAddress(Number(value))} options={(free.data?.rows ?? []).map((one) => ({ value: one.id, label: `${one.alias || one.ip}:${one.port}` }))} />
                    </Field>
                </div>
                <Numbers now={now} onChange={setNow} />
            </div>
            <Dialog.Footer>
                <Button.Text disabled={busy} onClick={onClose}>
                    {t('cancel')}
                </Button.Text>
                <Button disabled={!ready} isLoading={busy} onClick={() => void create()}>
                    {t('servers.create')}
                </Button>
            </Dialog.Footer>
        </Dialog>
    );
}
