<?php

use Symfony\Component\Finder\Finder;
use Symfony\Component\Finder\SplFileInfo;

// GOVERNANCE §6.5 and the Engineering Owner decision of 2026-12-06: start and
// complete stay internal until P4-T07, which adds the route, the permission
// and the checklist. P4-T06 delivered the confirmation hash, still internal.
// Nothing in the application may name them yet: no route or
// route closure, controller, command, job, listener, Policy, seeder, factory,
// configuration, view or migration. Lifting this guard changes a test
// expectation and needs the Owner's approval (§6.4). Cancel has no such
// dependency and is not guarded.
//
// A scan instead of a Pest arch test: the arch test covers only autoloaded
// classes, and parsing every class kept enough memory to break the suite at
// PHP's default 128M limit.
it('names start and complete nowhere in the application but in their own classes', function () {
    $files = Finder::create()
        ->files()
        ->name('*.php')
        ->in(array_map('base_path', ['app', 'routes', 'bootstrap', 'config', 'resources', 'database']))
        ->exclude('cache')
        ->notPath(['Domain/Assessments/Actions/StartAssessment.php', 'Domain/Assessments/Actions/CompleteAssessment.php']);

    $references = collect(iterator_to_array($files, false))
        ->filter(fn (SplFileInfo $file) => preg_match('/\b(StartAssessment|CompleteAssessment)\b/', $file->getContents()) === 1)
        ->map(fn (SplFileInfo $file) => $file->getRelativePathname())
        ->values()
        ->all();

    expect(iterator_count($files))->toBeGreaterThan(100)
        ->and($references)->toBe([]);
});
