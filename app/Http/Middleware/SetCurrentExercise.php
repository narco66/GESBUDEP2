<?php

namespace App\Http\Middleware;

use App\Models\Exercise;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SetCurrentExercise
{
    public function handle(Request $request, Closure $next): Response
    {
        $exerciseId = session('current_exercise_id');

        if ($exerciseId) {
            $exercise = Exercise::query()->find($exerciseId);
        } else {
            $exercise = Exercise::current();
            if ($exercise) {
                session(['current_exercise_id' => $exercise->id]);
            }
        }

        if ($exercise) {
            view()->share('currentExercise', $exercise);
            $request->attributes->set('current_exercise', $exercise);
        }

        return $next($request);
    }
}
