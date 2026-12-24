import { http } from '@pterodactyl/sdk';
import { queryOptions, useQuery } from '@tanstack/react-query';

export type Right = string;

export interface Role {
    name: string;
    color: string;
    rights: Right[];
    limited: boolean;
    listed: boolean;
    admins: boolean;
    keys: boolean;
    servers: number;
    places: Record<'nodes' | 'eggs' | 'owners' | 'servers', Record<string, string>>;
    people: number[] | null;
    theirs: number[];
    until: string | null;
    soon: boolean;
    twofactor: boolean;
}

export interface Me {
    look: boolean;
    role: Role | null;
}

export const own = '/api/client/extensions/staff';

export const meQuery = queryOptions({
    queryKey: ['staff', 'me'],
    queryFn: async () => (await http.get<Me>(own)).data,
    // A role can end while the page is open. People without one are asked about once and then left alone.
    refetchInterval: ({ state }) => (state.data?.role || state.data?.look ? 60_000 : false),
    staleTime: ({ state }) => (state.data && !state.data.role && !state.data.look ? Infinity : 15_000),
});

export const useMe = () => useQuery(meQuery).data;

/** Only people with a role see the page. */
export const useHasRole = (): boolean => {
    const me = useMe();
    return Boolean(me?.role || me?.look);
};

export interface Page<T> {
    rows: T[];
    page: number;
    pages: number;
    total: number;
}

/** A list from the panel's own administration, as far as the role may see it. */
export async function list<T>(path: string, params: Record<string, string | number | undefined>): Promise<Page<T>> {
    const { data } = await http.get<{ data: { attributes: T }[]; meta: { pagination?: { current_page?: number; total_pages?: number; total?: number } } }>(`/api/admin/${path}`, { params });
    const rows = data.data.map((one) => one.attributes);
    return { rows, page: data.meta.pagination?.current_page ?? 1, pages: data.meta.pagination?.total_pages ?? 1, total: data.meta.pagination?.total ?? rows.length };
}

export async function one<T>(path: string, params: Record<string, string> = {}): Promise<T> {
    return (await http.get<{ attributes: T }>(`/api/admin/${path}`, { params })).data.attributes;
}

export interface Server {
    id: number;
    uuid: string;
    identifier: string;
    name: string;
    description: string | null;
    status: string | null;
    suspended: boolean;
    limits: { memory: number; swap: number; disk: number; io: number; cpu: number; threads: string | null };
    feature_limits: { databases: number | null; allocations: number | null; backups: number | null };
    relationships?: { user?: { id: number; username: string }; node?: { id: number; name: string }; egg?: { id: number; name: string }; allocation?: Address };
}

export interface Address {
    id: number;
    ip: string;
    alias: string | null;
    port: number;
    server_name?: string | null;
    assigned?: boolean;
}

export interface Person {
    id: number;
    username: string;
    email: string;
    first_name: string;
    last_name: string;
    root_admin: boolean;
    '2fa': boolean;
    servers_count: number;
}

export interface Node {
    id: number;
    name: string;
    description: string | null;
    public: boolean;
    maintenance_mode: boolean;
    fqdn: string;
    memory: number;
    disk: number;
    allocated_resources: { memory: number; disk: number };
}

export interface Egg {
    id: number;
    name: string;
    description: string | null;
    docker_images: Record<string, string>;
    relationships?: { variables?: { name: string; description: string; env_variable: string; default_value: string | null; user_editable: boolean }[] };
}
