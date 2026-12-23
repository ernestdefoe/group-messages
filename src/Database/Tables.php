<?php

namespace ErnestDefoe\GroupMessages\Database;

use Illuminate\Database\Query\Builder as Query;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Schema\Builder;
use RuntimeException;

/**
 * Group Messages' two tables beside flarum/messages' own.
 *
 * Until 2.3 they were dialog_message_reactions and dialog_message_replies. fof/reactions 2.1.2
 * creates a dialog_message_reactions of its own, with other columns, so on a forum with both its
 * migration failed on ours. Ours now carry the extension's name, which neither core nor FoF uses.
 */
final class Tables
{
    public const REACTIONS = 'group_messages_reactions';

    public const REPLIES = 'group_messages_replies';

    /** Where 2.2.1 and earlier kept them. */
    public const OLD_REACTIONS = 'dialog_message_reactions';

    public const OLD_REPLIES = 'dialog_message_replies';

    /**
     * One row per (message, user, reaction): a user can add several distinct reactions to a message,
     * not the same one twice. message_id and user_id reference INT UNSIGNED columns.
     */
    public static function reactions(Blueprint $table, Builder $schema): void
    {
        $table->bigIncrements('id');
        $table->unsignedInteger('message_id');
        $table->unsignedInteger('user_id');
        $table->string('reaction', 60);
        $table->dateTime('created_at')->nullable();

        // The generated name passes MySQL's 64 characters once the table prefix is longer than
        // 5 characters, so it is named, and from the prefix: index names are schema-wide on
        // PostgreSQL and SQLite, and two forums can share one database.
        $table->unique(['message_id', 'user_id', 'reaction'], $schema->getConnection()->getTablePrefix().'gm_reaction_unique');
        $table->index('message_id');

        $table->foreign('message_id')->references('id')->on('dialog_messages')->cascadeOnDelete();
        $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
    }

    /**
     * A message can point at an earlier message in the same dialog, keyed by the replying message.
     * If the replied-to message is deleted, the reference goes; the reply itself stays.
     */
    public static function replies(Blueprint $table): void
    {
        $table->unsignedInteger('message_id')->primary();
        $table->unsignedInteger('reply_to_id');

        $table->foreign('message_id')->references('id')->on('dialog_messages')->cascadeOnDelete();
        $table->foreign('reply_to_id')->references('id')->on('dialog_messages')->cascadeOnDelete();
    }

    /**
     * Move one of our tables from its old name to the new one, rows and all.
     *
     * The new table is made under its own name (so every key, index and sequence gets a name of its
     * own, never the old one fof/reactions now uses), the rows are copied, and the old table is
     * dropped only once every row is in the new one. Run again after breaking off, it carries on.
     *
     * It acts only on a table that is OURS: one with all of $marks among its columns. Another
     * extension's table of the same name (fof/reactions' has dialog_message_id and reaction_id) is
     * never read, renamed or dropped.
     *
     * @param list<string> $marks columns only our old table has
     * @param list<string> $match columns that identify a row (its unique key)
     * @param callable(Blueprint, Builder): void $define
     */
    public static function move(Builder $schema, string $old, string $new, array $marks, array $match, callable $define): void
    {
        if (! $schema->hasTable($old) || ! $schema->hasColumns($old, $marks)) {
            return;
        }

        if (! $schema->hasTable($new)) {
            $schema->create($new, fn (Blueprint $table) => $define($table, $schema));
        }

        $db = $schema->getConnection();

        // Rows already copied before a break are skipped by the new table's keys.
        $db->table($old)->orderBy($match[0])->chunk(500, function ($rows) use ($db, $new) {
            $db->table($new)->insertOrIgnore($rows->map(fn ($row) => (array) $row)->all());
        });

        $missing = $db->table($old.' as o')
            ->whereNotExists(function (Query $query) use ($new, $match) {
                $query->selectRaw('1')->from($new.' as n');

                foreach ($match as $column) {
                    $query->whereColumn("n.$column", "o.$column");
                }
            })
            ->count();

        if ($missing > 0) {
            throw new RuntimeException("Group Messages: $missing row(s) of $old did not reach $new, so $old was kept. Run `php flarum migrate` again.");
        }

        // Copied ids leave PostgreSQL's sequence behind; MySQL and SQLite move theirs on insert.
        if ($db->getDriverName() === 'pgsql' && $schema->hasColumn($new, 'id')) {
            $table = $db->getTablePrefix().$new;
            $db->statement("select setval(pg_get_serial_sequence(?, 'id'), coalesce((select max(id) from \"$table\"), 1), (select count(*) from \"$table\") > 0)", [$table]);
        }

        $schema->drop($old);
    }
}
