<?php

declare(strict_types=1);

namespace Staff;

/** Every right there is. What is not in here cannot be given to anybody. */
final class Rights
{
    /** Right => rights it does not work without. The part before the dot is its group. */
    public const array ALL = [
        'servers.see' => [],
        'servers.files' => ['servers.see'],
        'servers.backups' => ['servers.see'],
        'servers.startup' => ['servers.see'],
        'servers.reinstall' => ['servers.see'],
        'servers.limits' => ['servers.see'],
        'servers.suspend' => ['servers.see'],
        'servers.create' => ['servers.see', 'people.see', 'nodes.see', 'allocations.see', 'eggs.see'],
        'servers.delete' => ['servers.see'],
        // Each on its own, as in the panel: a friend may restart a server and read along without typing commands.
        'console.read' => ['servers.see'],
        'console.write' => ['servers.see', 'console.read'],
        'power.start' => ['servers.see'],
        'power.restart' => ['servers.see'],
        'power.stop' => ['servers.see'],
        'power.kill' => ['servers.see', 'power.stop'],
        'people.see' => [],
        'people.change' => ['people.see'],
        'people.password' => ['people.see'],
        'people.twofactor' => ['people.see'],
        'nodes.see' => [],
        'nodes.change' => ['nodes.see'],
        'allocations.see' => ['nodes.see'],
        'allocations.change' => ['allocations.see', 'nodes.see'],
        'eggs.see' => [],
        'eggs.change' => ['eggs.see'],
        'databases.see' => ['servers.see'],
        'databases.change' => ['databases.see', 'servers.see'],
        'settings.see' => [],
        'settings.change' => ['settings.see'],
        'extensions.see' => [],
        'activity.see' => [],
    ];

    /** What a right means on the pages of a server, in the panel's own words for subusers. */
    private const array ON_SERVER = [
        'console.read' => ['websocket.connect'],
        'console.write' => ['control.console'],
        'power.start' => ['control.start'],
        'power.restart' => ['control.restart'],
        // The panel and its nodes have one name for "stop" and "force to stop". Whoever may only stop does not get it, or an open console
        // would kill the server as well. They stop servers with our own button, see ServerDoor.
        'power.kill' => ['control.stop'],
        'servers.files' => ['file.read', 'file.read-content', 'file.create', 'file.update', 'file.delete', 'file.archive'],
        'servers.backups' => ['backup.read', 'backup.create', 'backup.delete'],
        'servers.startup' => ['startup.read', 'startup.update'],
        'servers.reinstall' => ['settings.reinstall'],
        // Never database.view_password: the password of a database is a secret.
        'databases.see' => ['database.read'],
        'databases.change' => ['database.create', 'database.update', 'database.delete'],
        'allocations.see' => ['allocation.read'],
        'allocations.change' => ['allocation.create', 'allocation.update', 'allocation.delete'],
        'activity.see' => ['activity.read'],
    ];

    public const array READY = [
        'viewer' => ['color' => 'muted', 'rights' => ['servers.see', 'people.see', 'nodes.see', 'allocations.see', 'eggs.see', 'databases.see', 'settings.see', 'extensions.see', 'activity.see']],
        'helper' => ['color' => 'success', 'rights' => ['servers.see', 'console.read', 'power.restart']],
        'support' => ['color' => 'accent', 'rights' => ['servers.see', 'console.read', 'console.write', 'power.start', 'power.restart', 'power.stop', 'power.kill', 'servers.files', 'servers.backups', 'servers.startup', 'databases.see', 'people.see', 'people.password', 'people.twofactor']],
        'technician' => ['color' => 'warning', 'rights' => ['servers.see', 'console.read', 'console.write', 'power.start', 'power.restart', 'power.stop', 'power.kill', 'servers.files', 'servers.backups', 'servers.startup', 'servers.reinstall', 'servers.limits', 'servers.suspend', 'servers.create', 'people.see', 'nodes.see', 'nodes.change', 'allocations.see', 'allocations.change', 'eggs.see', 'eggs.change', 'databases.see', 'databases.change', 'activity.see']],
    ];

    /** What can do harm on servers. A role with one of these that counts everywhere is asked about before it is saved. */
    public const array HEAVY = ['console.write', 'servers.files', 'servers.startup', 'people.change', 'people.password', 'people.twofactor'];

    /** The right for each signal of POST /power. */
    public const array SIGNALS = ['start' => 'power.start', 'restart' => 'power.restart', 'stop' => 'power.stop', 'kill' => 'power.kill'];

    public const array COLORS = ['accent', 'success', 'warning', 'destructive', 'muted'];

    /**
     * Known rights whose conditions are met; everything else falls away.
     *
     * @param  array<mixed>  $rights
     * @return list<string>
     */
    public static function clean(array $rights): array
    {
        $rights = array_values(array_intersect(array_keys(self::ALL), array_filter($rights, is_string(...))));
        do {
            $before = count($rights);
            $rights = array_values(array_filter($rights, fn (string $one): bool => array_diff(self::ALL[$one], $rights) === []));
        } while (count($rights) !== $before);

        return $rights;
    }

    /**
     * @param  list<string>  $rights
     * @return list<string>
     */
    public static function onServer(array $rights): array
    {
        $abilities = array_merge(...array_values(array_intersect_key(self::ON_SERVER, array_flip($rights))), ...[[]]);
        // A backup is every file of the server, so both ways need the files too.
        if (in_array('servers.backups', $rights, true) && in_array('servers.files', $rights, true)) {
            array_push($abilities, 'backup.download', 'backup.restore');
        }

        return $abilities;
    }
}
