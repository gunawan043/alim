<?php

namespace Tests\Feature\Routing;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Route;
use ReflectionMethod;
use ReflectionNamedType;
use Tests\TestCase;

/**
 * Laravel mengisi argumen controller menurut POSISI parameter route, bukan
 * nama. Method di grup `{userId}/...` yang lupa menerima `string $userId`
 * menerima userId sebagai `$id` → halaman 404/500 atau aksi salah sasaran.
 * Tes ini gagal bila ada route baru dengan argumen tergeser.
 */
class RouteParameterAlignmentTest extends TestCase
{
    /**
     * Method yang sengaja membaca parameter lewat nama ($request->route('…'))
     * karena dipakai beberapa route dengan bentuk parameter berbeda.
     */
    private const READS_PARAMETERS_BY_NAME = [
        'App\Http\Controllers\GtkWizardController@indexByWorkUnit',
    ];

    private const USER_PARAMETER_NAMES = ['userId', 'user_id', 'uid'];

    public function test_controller_arguments_line_up_with_route_parameters(): void
    {
        $problems = [];

        foreach (Route::getRoutes() as $route) {
            $action = $route->getActionName();
            if (! str_contains($action, '@') || in_array($action, self::READS_PARAMETERS_BY_NAME, true)) {
                continue;
            }

            [$class, $method] = explode('@', $action);
            if (! class_exists($class) || ! method_exists($class, $method)) {
                continue;
            }

            $routeParams = $route->parameterNames();
            $positional = $this->positionalParameters(new ReflectionMethod($class, $method), $routeParams);

            if ($this->isShifted($routeParams, $positional)) {
                $problems[] = sprintf('%s %s → %s(%s)', implode('|', $route->methods()), $route->uri(), class_basename($class).'@'.$method, implode(', ', $positional));
            }
        }

        $this->assertSame([], $problems, "Argumen controller tergeser dari parameter route:\n".implode("\n", $problems));
    }

    /**
     * @param  list<string>  $routeParams
     * @return list<string>
     */
    private function positionalParameters(ReflectionMethod $method, array $routeParams): array
    {
        $names = [];

        foreach ($method->getParameters() as $parameter) {
            $type = $parameter->getType();
            $isClass = $type instanceof ReflectionNamedType && ! $type->isBuiltin();

            if ($isClass) {
                // Model ber-binding implisit tetap mengambil posisi; kelas lain disuntik container.
                if (is_subclass_of($type->getName(), Model::class) && in_array($parameter->getName(), $routeParams, true)) {
                    $names[] = $parameter->getName();
                }

                continue;
            }

            $names[] = $parameter->getName();
        }

        return $names;
    }

    /**
     * @param  list<string>  $routeParams
     * @param  list<string>  $positional
     */
    private function isShifted(array $routeParams, array $positional): bool
    {
        if ($positional === [] || $routeParams === []) {
            return false;
        }

        $routeHasUser = $routeParams[0] === 'userId';
        $methodHasUser = in_array($positional[0], self::USER_PARAMETER_NAMES, true);

        if ($routeHasUser !== $methodHasUser) {
            return true;
        }

        foreach ($positional as $index => $name) {
            $routeIndex = array_search($name, $routeParams, true);
            if ($routeIndex !== false && $routeIndex !== $index) {
                return true;
            }
        }

        return false;
    }
}
