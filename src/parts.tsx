import { Button, Dialog, Input, Label, Spinner, toast, useDebouncedCallback } from '@pterodactyl/sdk';
import { useQueryClient } from '@tanstack/react-query';
import { type ReactNode, useEffect, useId, useState } from 'react';
import { exactly, useWords } from './words';

export const Dot = ({ color }: { color: string }) => <span aria-hidden className='staffx-dot' data-color={color} />;

export function RoleName({ name, color }: { name: string; color: string }) {
    return (
        <span className='staffx-role'>
            <Dot color={color} />
            <bdi>{name}</bdi>
        </span>
    );
}

/** Where a role counts, one line for each kind of place. */
export function Where({ limited, admins, places }: { limited: boolean; admins: boolean; places: Record<string, string[]> }) {
    const { t } = useWords();
    if (!limited) return <span>{t(admins ? 'admin.reach_admins' : 'admin.reach_all')}</span>;
    return (
        <>
            {Object.entries(places).map(([kind, names]) =>
                names.length ? (
                    <span key={kind}>
                        {t(`limit.${kind}`)}:{' '}
                        {names.map((name, at) => (
                            <span key={name}>
                                {at > 0 && ', '}
                                <bdi>{name}</bdi>
                            </span>
                        ))}
                    </span>
                ) : null
            )}
        </>
    );
}

export function When({ at }: { at: string }) {
    const { locale } = useWords();
    return (
        <time dateTime={at} className='staffx-when'>
            <bdi>{exactly(at, locale)}</bdi>
        </time>
    );
}

/** Loading, or what went wrong with a way to try again. */
export function Pending({ error, again }: { error: unknown; again: () => void }) {
    const { t, problem } = useWords();
    return error ? (
        <div role='alert' className='staffx-problem'>
            <p>{problem(error)}</p>
            <Button isSecondary onClick={again}>
                {t('again')}
            </Button>
        </div>
    ) : (
        <div className='staffx-loading'>
            <Spinner centered />
        </div>
    );
}

export const Empty = ({ children }: { children: ReactNode }) => <p className='staffx-empty'>{children}</p>;

/** A question before something that is hard to undo, with our words and in our direction. */
export function Ask({ title, confirm, busy, onYes, onClose, children }: { title: string; confirm: string; busy: boolean; onYes: () => void; onClose: () => void; children: ReactNode }) {
    const { t, dir } = useWords();
    useEffect(
        () => () => {
            // The row with the button that asked may be gone. The keyboard then goes on at the top of the page.
            setTimeout(() => document.activeElement === document.body && document.querySelector<HTMLElement>('.staffx-new, .staffx-tab')?.focus(), 350);
        },
        []
    );
    return (
        <Dialog open title={title} onClose={() => !busy && onClose()}>
            <p dir={dir} className='staffx-ask'>
                {children}
            </p>
            <Dialog.Footer>
                <Button.Text disabled={busy} onClick={onClose}>
                    {t('cancel')}
                </Button.Text>
                <Button.Danger isLoading={busy} onClick={onYes}>
                    {confirm}
                </Button.Danger>
            </Dialog.Footer>
        </Dialog>
    );
}

export function Field({ id, label, help, wrong, children }: { id: string; label: string; help?: ReactNode; wrong?: string; children: ReactNode }) {
    return (
        <div className='staffx-field'>
            <Label htmlFor={id}>{label}</Label>
            {children}
            {(wrong || help) && (
                <p className={wrong ? 'staffx-help staffx-wrong' : 'staffx-help'} role={wrong ? 'alert' : undefined}>
                    {wrong || help}
                </p>
            )}
        </div>
    );
}

export function TextField({ label, value, onChange, help, wrong, type = 'text', max = 191 }: { label: string; value: string; onChange: (value: string) => void; help?: string; wrong?: string; type?: string; max?: number }) {
    const id = useId();
    return (
        <Field id={id} label={label} help={help} wrong={wrong}>
            <Input id={id} type={type} value={value} maxLength={max} autoComplete='off' onChange={(event) => onChange(event.currentTarget.value)} />
        </Field>
    );
}

export function Search({ label, onSearch }: { label: string; onSearch: (text: string) => void }) {
    const [typed, setTyped] = useState('');
    const later = useDebouncedCallback((text: string) => onSearch(text.trim()), 300);
    return (
        <Input
            type='search'
            className='staffx-search'
            aria-label={label}
            placeholder={label}
            value={typed}
            maxLength={100}
            autoComplete='off'
            onChange={(event) => {
                setTyped(event.currentTarget.value);
                later(event.currentTarget.value);
            }}
        />
    );
}

export function Tabs<T extends string>({ label, value, choices, onChange }: { label: string; value: T; choices: { value: T; label: string }[]; onChange: (value: T) => void }) {
    return (
        <div role='group' aria-label={label} className='staffx-tabs'>
            {choices.map((one) => (
                <button key={one.value} type='button' aria-pressed={one.value === value} className='staffx-tab' onClick={() => onChange(one.value)}>
                    {one.label}
                </button>
            ))}
        </div>
    );
}

export function Pager({ page, pages, onPage }: { page: number; pages: number; onPage: (page: number) => void }) {
    const { t } = useWords();
    return pages > 1 ? (
        <nav className='staffx-pager' aria-label={t('pages')}>
            <Button isSecondary size='small' disabled={page <= 1} onClick={() => onPage(page - 1)}>
                {t('previous')}
            </Button>
            <span>{t('page_of', { page, pages })}</span>
            <Button isSecondary size='small' disabled={page >= pages} onClick={() => onPage(page + 1)}>
                {t('next')}
            </Button>
        </nav>
    ) : null;
}

export function Action({ children, onClick, danger = false }: { children: ReactNode; onClick: () => void; danger?: boolean }) {
    return (
        <button type='button' className={danger ? 'staffx-action staffx-danger' : 'staffx-action'} onClick={onClick}>
            {children}
        </button>
    );
}

/** Runs one change: busy while it runs, the lists afresh afterwards, a sentence when it fails. */
export function useRun() {
    const { t, problem } = useWords();
    const client = useQueryClient();
    const [busy, setBusy] = useState(false);
    const fresh = () => client.invalidateQueries({ queryKey: ['staff'], predicate: (query) => query.queryKey[1] !== 'words' });
    const run = async (what: () => Promise<unknown>, done?: string, after?: () => void) => {
        setBusy(true);
        try {
            await what();
            // The list is right before the dialog goes, so nobody sees what is gone already.
            await fresh();
            if (done) toast.success(t(done));
            after?.();
        } catch (cause) {
            toast.error(problem(cause));
            void fresh();
        } finally {
            setBusy(false);
        }
    };
    return { busy, run };
}
