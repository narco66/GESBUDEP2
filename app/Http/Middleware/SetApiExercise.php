<?php

namespace App\Http\Middleware;

use App\Models\Exercise;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SetApiExercise
{
    public function handle(Request $request, Closure $next): Response
    {
        $exerciseId = $request->header('X-Exercise-Id');

        $exercise = $exerciseId
            ? Exercise::query()->find($exerciseId)
            : Exercise::current();

        if ($exercise) {
            $request->attributes->set('current_exercise', $exercise);
        }

        return $next($request);
    }
}
