<?php

namespace App\Exceptions;

use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Explains why the database refused to delete a record that is still in use.
 */
class RecordInUse
{
    /** MySQL: "Cannot delete or update a parent row: a foreign key constraint fails" */
    private const ROW_IS_REFERENCED = 1451;

    public static function render(QueryException $e, Request $request): ?JsonResponse
    {
        if (($e->errorInfo[1] ?? null) !== self::ROW_IS_REFERENCED
            || !$request->expectsJson()
            || !preg_match('/^delete from `(\w+)`/i', $e->getSql(), $sql)) {
            return null;
        }

        return response()->json(['message' => self::message($e, $sql[1])], Response::HTTP_CONFLICT);
    }

    private static function message(QueryException $e, string $table): string
    {
        $record = self::label(Str::singular($table));

        // ...fails (`db`.`members`, CONSTRAINT `x` FOREIGN KEY (`branch_id`) REFERENCES `branches` (`id`))
        $found = preg_match(
            '/`\.`(\w+)`, CONSTRAINT `[^`]+` FOREIGN KEY \(`(\w+)`\) REFERENCES `(\w+)`/',
            $e->errorInfo[2] ?? '',
            $link
        );

        $count = $found && $link[3] === $table && count($e->getBindings()) === 1
            ? DB::table($link[1])->where($link[2], $e->getBindings()[0])->count()
            : 0;

        if ($count === 0) {
            return "This {$record} is still in use, so it cannot be deleted.";
        }

        $usedBy = number_format($count) . ' ' . self::label(Str::plural(Str::singular($link[1]), $count));

        // Nearly every table records its user, so the one MySQL names is only an example
        if ($table === 'users') {
            return "This user is linked to existing records (for example, {$usedBy}), so it cannot be deleted.";
        }

        return "This {$record} still has {$usedBy}, so it cannot be deleted. Reassign or remove "
            . ($count === 1 ? 'it' : 'them') . ' first.';
    }

    private static function label(string $table): string
    {
        return str_replace(['_', 'fee collect'], [' ', 'fee collection'], $table);
    }
}
