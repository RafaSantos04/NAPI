<?php

use App\Domain\ApiInventory\OpenApiParser;
use App\Http\Controllers\Api\V1\ApiEndpointController;
use App\Http\Controllers\Api\V1\ApiSpecificationController;
use App\Http\Controllers\Api\V1\ApiSpecificationStatusController;
use App\Http\Controllers\Api\V1\ApiSpecificationVersionController;
use App\Http\Controllers\Api\V1\ApplicationController;
use App\Http\Controllers\Api\V1\ApplicationStatusController;
use App\Http\Controllers\Api\V1\AssessmentController;
use App\Http\Controllers\Api\V1\AssessmentStatusController;
use App\Http\Controllers\Api\V1\Auth\AuthController;
use App\Http\Controllers\Api\V1\Auth\TokenController;
use App\Http\Controllers\Api\V1\EnvironmentController;
use App\Http\Controllers\Api\V1\EnvironmentStatusController;
use App\Http\Controllers\Api\V1\MenuController;
use App\Http\Controllers\Api\V1\OrganizationController;
use App\Http\Controllers\Api\V1\OrganizationMembershipController;
use App\Http\Controllers\Api\V1\ProfileController;
use App\Http\Controllers\Api\V1\ProjectController;
use App\Http\Controllers\Api\V1\ProjectStatusController;
use App\Http\Controllers\Api\V1\UserController;
use App\Http\Controllers\Api\V1\UserProfileController;
use App\Http\Controllers\Api\V1\UserStatusController;
use App\Http\Middleware\LimitRequestBodySize;
use App\Http\Middleware\RejectInvalidUtf8;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    // Public auth route. Its rate limit lives in VerifyLoginCredentials,
    // shared with the admin login (ADR-0013).
    Route::post('/auth/login', [AuthController::class, 'login'])
        ->name('auth.login');

    // Camadas (ADR-0008): autenticação (token válido + usuário ativo) →
    // ability do token pelo método HTTP → permissão funcional
    // (`permission:{key}.{action}`) → Policy → invariantes de domínio.
    // O limiter por usuário vem depois da autenticação: sem token, 401.
    Route::middleware(['auth:sanctum', 'token.ability', 'throttle:authenticated'])->group(function () {
        Route::post('/auth/logout', [AuthController::class, 'logout'])
            ->name('auth.logout');
        Route::get('/auth/me', [AuthController::class, 'me'])
            ->name('auth.me');

        // Token management (só os tokens do próprio usuário)
        Route::apiResource('tokens', TokenController::class)
            ->only(['index', 'store', 'destroy'])
            ->whereNumber('token');

        // Organization is explicit in tenant-aware URLs. The context
        // middleware identifies it before the existing permission layer;
        // membership and Policies still decide access (ADR-0011).
        Route::get('/organizations', [OrganizationController::class, 'index'])
            ->name('organizations.index');
        Route::post('/organizations', [OrganizationController::class, 'store'])
            ->name('organizations.store');

        Route::prefix('organizations/{organization}')
            ->middleware('organization.context')
            ->scopeBindings()
            ->group(function () {
                Route::get('/', [OrganizationController::class, 'show'])
                    ->middleware('permission:organizations.view')
                    ->name('organizations.show');
                Route::patch('/', [OrganizationController::class, 'update'])
                    ->middleware('permission:organizations.update')
                    ->name('organizations.update');

                Route::get('/members', [OrganizationMembershipController::class, 'index'])
                    ->middleware('permission:members.view')
                    ->name('organizations.members.index');
                Route::post('/members', [OrganizationMembershipController::class, 'store'])
                    ->middleware('permission:members.manage')
                    ->name('organizations.members.store');
                Route::patch('/members/{membership}', [OrganizationMembershipController::class, 'update'])
                    ->middleware('permission:members.manage')
                    ->name('organizations.members.update');
                Route::delete('/members/{membership}', [OrganizationMembershipController::class, 'destroy'])
                    ->middleware('permission:members.manage')
                    ->name('organizations.members.destroy');

                // Project tree (P2, ADR-0012). No DELETE: archiving keeps history.
                Route::get('/projects', [ProjectController::class, 'index'])
                    ->middleware('permission:projects.view')
                    ->name('organizations.projects.index');
                Route::post('/projects', [ProjectController::class, 'store'])
                    ->middleware('permission:projects.create')
                    ->name('organizations.projects.store');
                Route::get('/projects/{project}', [ProjectController::class, 'show'])
                    ->middleware('permission:projects.view')
                    ->name('organizations.projects.show');
                Route::patch('/projects/{project}', [ProjectController::class, 'update'])
                    ->middleware('permission:projects.update')
                    ->name('organizations.projects.update');
                // Every role able to archive anything holds `archive_own`;
                // the Policy decides which projects it reaches.
                Route::post('/projects/{project}/archive', [ProjectStatusController::class, 'archive'])
                    ->middleware('permission:projects.archive_own')
                    ->name('organizations.projects.archive');
                Route::post('/projects/{project}/restore', [ProjectStatusController::class, 'restore'])
                    ->middleware('permission:projects.archive_own')
                    ->name('organizations.projects.restore');

                // {application} is scoped to {project}, itself scoped to the
                // organization: another project's application is a 404.
                Route::get('/projects/{project}/applications', [ApplicationController::class, 'index'])
                    ->middleware('permission:applications.view')
                    ->name('organizations.projects.applications.index');
                Route::post('/projects/{project}/applications', [ApplicationController::class, 'store'])
                    ->middleware('permission:applications.create')
                    ->name('organizations.projects.applications.store');
                Route::get('/projects/{project}/applications/{application}', [ApplicationController::class, 'show'])
                    ->middleware('permission:applications.view')
                    ->name('organizations.projects.applications.show');
                Route::patch('/projects/{project}/applications/{application}', [ApplicationController::class, 'update'])
                    ->middleware('permission:applications.update')
                    ->name('organizations.projects.applications.update');
                Route::post('/projects/{project}/applications/{application}/archive', [ApplicationStatusController::class, 'archive'])
                    ->middleware('permission:applications.archive_own')
                    ->name('organizations.projects.applications.archive');
                Route::post('/projects/{project}/applications/{application}/restore', [ApplicationStatusController::class, 'restore'])
                    ->middleware('permission:applications.archive_own')
                    ->name('organizations.projects.applications.restore');

                // {environment} is scoped to {application}, and so on up to
                // the organization.
                Route::prefix('/projects/{project}/applications/{application}/environments')
                    ->name('organizations.projects.applications.environments.')
                    ->group(function () {
                        Route::get('/', [EnvironmentController::class, 'index'])
                            ->middleware('permission:environments.view')
                            ->name('index');
                        Route::post('/', [EnvironmentController::class, 'store'])
                            ->middleware('permission:environments.create')
                            ->name('store');
                        Route::get('/{environment}', [EnvironmentController::class, 'show'])
                            ->middleware('permission:environments.view')
                            ->name('show');
                        Route::patch('/{environment}', [EnvironmentController::class, 'update'])
                            ->middleware('permission:environments.update')
                            ->name('update');
                        Route::post('/{environment}/archive', [EnvironmentStatusController::class, 'archive'])
                            ->middleware('permission:environments.archive_own')
                            ->name('archive');
                        Route::post('/{environment}/restore', [EnvironmentStatusController::class, 'restore'])
                            ->middleware('permission:environments.archive_own')
                            ->name('restore');
                    });

                // Assessments (P4, ADR-0015, item 20): creating needs the parent
                // environment; the rest is shallow, with {assessment} scoped to
                // the organization. No start or complete route yet, and no DELETE.
                Route::post('/projects/{project}/applications/{application}/environments/{environment}/assessments', [AssessmentController::class, 'store'])
                    ->middleware('permission:assessments.create')
                    ->name('organizations.projects.applications.environments.assessments.store');

                Route::prefix('/assessments')
                    ->name('organizations.assessments.')
                    ->group(function () {
                        Route::get('/', [AssessmentController::class, 'index'])
                            ->middleware('permission:assessments.view')
                            ->name('index');
                        Route::get('/{assessment}', [AssessmentController::class, 'show'])
                            ->middleware('permission:assessments.view')
                            ->name('show');
                        Route::patch('/{assessment}', [AssessmentController::class, 'update'])
                            ->middleware('permission:assessments.update')
                            ->name('update');
                        // Every role holds `cancel_own`; the Policy decides
                        // which assessments it reaches.
                        Route::post('/{assessment}/cancel', [AssessmentStatusController::class, 'cancel'])
                            ->middleware('permission:assessments.cancel_own')
                            ->name('cancel');
                    });

                // API specifications (P3, ADR-0014): listing and creating
                // need the parent application; the rest is shallow, with
                // {apiSpecification} scoped to the organization.
                Route::get('/projects/{project}/applications/{application}/api-specifications', [ApiSpecificationController::class, 'index'])
                    ->middleware('permission:api_specifications.view')
                    ->name('organizations.projects.applications.api-specifications.index');
                Route::post('/projects/{project}/applications/{application}/api-specifications', [ApiSpecificationController::class, 'store'])
                    ->middleware('permission:api_specifications.create')
                    ->name('organizations.projects.applications.api-specifications.store');

                Route::prefix('/api-specifications/{apiSpecification}')
                    ->name('organizations.api-specifications.')
                    ->group(function () {
                        Route::get('/', [ApiSpecificationController::class, 'show'])
                            ->middleware('permission:api_specifications.view')
                            ->name('show');
                        Route::patch('/', [ApiSpecificationController::class, 'update'])
                            ->middleware('permission:api_specifications.update')
                            ->name('update');
                        Route::post('/archive', [ApiSpecificationStatusController::class, 'archive'])
                            ->middleware('permission:api_specifications.archive_own')
                            ->name('archive');
                        Route::post('/restore', [ApiSpecificationStatusController::class, 'restore'])
                            ->middleware('permission:api_specifications.archive_own')
                            ->name('restore');

                        Route::get('/versions', [ApiSpecificationVersionController::class, 'index'])
                            ->middleware('permission:api_specifications.view')
                            ->name('versions.index');
                        // Import (ADR-0014, decisions 10 to 14): the 64 KB
                        // limit that runs before authentication gives way to
                        // 2 MB after the token, the permission and the
                        // import quotas. The body is the document itself, so
                        // its UTF-8 check is the parser's (422, audited).
                        Route::post('/versions', [ApiSpecificationVersionController::class, 'store'])
                            ->withoutMiddleware([LimitRequestBodySize::class.':'.LimitRequestBodySize::MAX_BYTES, RejectInvalidUtf8::class])
                            ->middleware([
                                'permission:api_specifications.import',
                                'throttle:api-imports',
                                LimitRequestBodySize::class.':'.OpenApiParser::MAX_BYTES,
                            ])
                            ->name('versions.store');
                        Route::get('/versions/{version}', [ApiSpecificationVersionController::class, 'show'])
                            ->middleware('permission:api_specifications.view')
                            ->name('versions.show');
                        Route::get('/versions/{version}/endpoints', [ApiEndpointController::class, 'index'])
                            ->middleware('permission:api_specifications.view')
                            ->name('versions.endpoints.index');
                    });
            });

        // Users
        Route::get('/users', [UserController::class, 'index'])
            ->middleware('permission:users.view')
            ->name('users.index');
        Route::get('/users/{user}', [UserController::class, 'show'])
            ->middleware('permission:users.view')
            ->name('users.show');
        Route::post('/users', [UserController::class, 'store'])
            ->middleware('permission:users.create')
            ->name('users.store');
        Route::put('/users/{user}', [UserController::class, 'update'])
            ->middleware('permission:users.update')
            ->name('users.update');
        Route::delete('/users/{user}', [UserController::class, 'destroy'])
            ->middleware('permission:users.delete')
            ->name('users.destroy');
        Route::put('/users/{user}/profiles', [UserProfileController::class, 'update'])
            ->middleware('permission:users.update')
            ->name('users.profiles.update');
        Route::post('/users/{user}/deactivate', [UserStatusController::class, 'deactivate'])
            ->middleware('permission:users.update')
            ->name('users.deactivate');
        Route::post('/users/{user}/activate', [UserStatusController::class, 'activate'])
            ->middleware('permission:users.update')
            ->name('users.activate');

        // Profiles
        Route::get('/profiles', [ProfileController::class, 'index'])
            ->middleware('permission:profiles.view')
            ->name('profiles.index');
        Route::post('/profiles', [ProfileController::class, 'store'])
            ->middleware('permission:profiles.create')
            ->name('profiles.store');
        Route::get('/profiles/{profile}', [ProfileController::class, 'show'])
            ->middleware('permission:profiles.view')
            ->name('profiles.show');
        Route::put('/profiles/{profile}', [ProfileController::class, 'update'])
            ->middleware('permission:profiles.update')
            ->name('profiles.update');
        Route::delete('/profiles/{profile}', [ProfileController::class, 'destroy'])
            ->middleware('permission:profiles.delete')
            ->name('profiles.destroy');
        Route::put('/profiles/{profile}/menus', [ProfileController::class, 'syncMenus'])
            ->middleware('permission:permissions.update')
            ->name('profiles.menus.update');

        // Menus. A árvore de navegação só projeta as permissões do próprio
        // ator, então qualquer usuário autenticado pode consultá-la.
        Route::get('/menus/tree', [MenuController::class, 'tree'])
            ->name('menus.tree');
        Route::get('/menus', [MenuController::class, 'index'])
            ->middleware('permission:menus.view')
            ->name('menus.index');
        Route::post('/menus', [MenuController::class, 'store'])
            ->middleware('permission:menus.create')
            ->name('menus.store');
        Route::get('/menus/{menu}', [MenuController::class, 'show'])
            ->middleware('permission:menus.view')
            ->name('menus.show');
        Route::put('/menus/{menu}', [MenuController::class, 'update'])
            ->middleware('permission:menus.update')
            ->name('menus.update');
        Route::delete('/menus/{menu}', [MenuController::class, 'destroy'])
            ->middleware('permission:menus.delete')
            ->name('menus.destroy');
    });
});
