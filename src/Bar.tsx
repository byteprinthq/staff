import { Button, http, toast } from '@pterodactyl/sdk';
import { useEffect, useState } from 'react';
import { createPortal } from 'react-dom';
import { own, useMe } from './api';
import { useWords } from './words';

/** Above the page and part of it, so it covers nothing. */
function useTop(): HTMLElement {
    const [top] = useState(() => document.createElement('div'));
    useEffect(() => {
        top.className = 'staffx-top';
        // Inside the panel's own layer, so its short messages and dialogs still come above.
        (document.getElementById('app') ?? document.body).prepend(top);
        return () => top.remove();
    }, [top]);
    return top;
}

/** On every page while an administrator looks at the panel as a role. */
export function Bar() {
    const me = useMe();
    return me?.look ? <Shown role={me.role?.name ?? null} /> : null;
}

function Shown({ role }: { role: string | null }) {
    const { t, dir, problem, ready, failed } = useWords();
    const [busy, setBusy] = useState(false);
    const no = t('why.looking');
    useEffect(() => {
        // The console talks to the node and not to the panel. The node ignores whoever only looks, so its buttons would do nothing without a word.
        const stop = (event: Event) => {
            const on = event.target;
            if (!(on instanceof Element)) return;
            const power = on.closest('button')?.parentElement?.parentElement?.querySelector(':scope > .staffx-power');
            const typed = event instanceof KeyboardEvent && event.key === 'Enter' && on instanceof HTMLInputElement && /^\/server\/[^/]+\/?$/.test(window.location.pathname);
            if (!typed && !(power && event.type === 'click')) return;
            event.preventDefault();
            event.stopImmediatePropagation();
            toast.error(no);
        };
        document.addEventListener('click', stop, true);
        document.addEventListener('keydown', stop, true);
        return () => {
            document.removeEventListener('click', stop, true);
            document.removeEventListener('keydown', stop, true);
        };
    }, [no]);
    const stop = async () => {
        setBusy(true);
        try {
            await http.delete(`${own}/look`);
            // The panel tells the browser only at the start who is an administrator.
            window.location.assign('/panel/staff');
        } catch (cause) {
            toast.error(problem(cause));
            setBusy(false);
        }
    };
    const top = useTop();
    // Without the words the button still has to be there: it is the way out.
    if (!ready && !failed) return null;
    return createPortal(
        <div dir={dir} role='status' className='staffx-bar'>
            <p>{role === null ? t('look.gone') : t('look.bar', { role })}</p>
            <Button size='small' isLoading={busy} onClick={() => void stop()}>
                {t('look.stop') || 'Stop looking'}
            </Button>
        </div>,
        top
    );
}

/** Marks the row with the buttons to start and stop, see above. */
export const Power = () => (useMe()?.look ? <span hidden className='staffx-power' /> : null);
