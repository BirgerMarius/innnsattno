<?php

namespace App\Http\Controllers;

class LearningController extends Controller
{
    public function index()
    {
        return view('learning.index');
    }

    public function drivingTheory()
    {
        $theory = json_decode(
            file_get_contents(resource_path('learning/teoriprove-klasse-b.json')),
            true,
            512,
            JSON_THROW_ON_ERROR,
        );

        return view('learning.driving-theory', ['theory' => $theory]);
    }

}
