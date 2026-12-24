import { http } from '@pterodactyl/sdk';
import { queryOptions } from '@tanstack/react-query';
import type { Say } from '../words';

export type Kind = 'nodes' | 'eggs' | 'owners' | 'servers';
export const kinds: Kind[] = ['nodes', 'eggs', 'owners', 'servers'];

export interface Limits extends Record<Kind, number[]> {
    only: boolean;
    admins: boolean;
}

export interface FullRole {
    id: number | null;
    name: string;
    color: string;
    rights: string[];
    limits: Limits;
    keys: boolean;
    servers: number;
}

export interface Member {
    id: number;
    role: number;
    username: string;
    email: string;
    twofactor: boolean;
    root: boolean;
    until: string | null;
    since: string;
}

export interface Setup {
    rights: Record<string, string[]>;
    ready: Record<string, { color: string; rights: string[] }>;
    colors: string[];
    twofactor: number;
    roles: (FullRole & { id: number })[];
    members: Member[];
    names: Record<Kind, Record<string, string>>;
    everywhere: [number, number];
    heavy: string[];
}

export interface Found {
    id: number;
    name: string;
    more: string | null;
    root: boolean;
}

export interface Done {
    id: number;
    event: string;
    text: string | null;
    right: string | null;
    role: string;
    who: string | null;
    gone: boolean;
    at: string;
    on: string[];
}

export const base = '/api/admin/extensions/staff';

export const setupQuery = queryOptions({ queryKey: ['staff', 'setup'], queryFn: async () => (await http.get<Setup>(base)).data });

export const find = async (kind: Kind, q: string) => (await http.get<{ found: Found[] }>(`${base}/find`, { params: { kind, q } })).data.found;

export const trail = async (page: number, person: number | null) => (await http.get<{ more: boolean; entries: Done[] }>(`${base}/trail`, { params: { page, person: person ?? undefined } })).data;

/** The rights in the order and groups of the list. */
export function groups(rights: Record<string, string[]>): [string, string[]][] {
    const all = new Map<string, string[]>();
    for (const right of Object.keys(rights)) {
        const group = right.split('.')[0] as string;
        all.set(group, [...(all.get(group) ?? []), right]);
    }
    return [...all];
}

/** Turning a right on brings those it builds on, turning one off takes those that build on it. */
export function toggle(rights: Record<string, string[]>, chosen: string[], right: string, on: boolean): string[] {
    if (on) return [...new Set([...chosen, right, ...(rights[right] ?? [])])];
    let left = chosen.filter((one) => one !== right);
    for (let before = -1; before !== left.length; ) {
        before = left.length;
        left = left.filter((one) => (rights[one] ?? []).every((needed) => left.includes(needed)));
    }
    return left;
}

/** The names of the places in the limits of a role. */
export const placesOf = (role: FullRole, setup: Setup, t: Say): Record<string, string[]> =>
    Object.fromEntries(kinds.map((kind) => [kind, role.limits[kind].map((id) => setup.names[kind][id] ?? t('limit.deleted', { id: String(id) }))]));
