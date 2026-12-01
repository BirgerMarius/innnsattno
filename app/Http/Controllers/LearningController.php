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

    public function printRevision()
    {
        return view('learning.print-booklet', ['booklet' => 'repetisjon', 'title' => 'Repetisjonshefte klasse B', 'pages' => 6]);
    }

    public function printPractice()
    {
        return view('learning.print-booklet', ['booklet' => 'prove', 'title' => 'Øvingsprøve klasse B', 'pages' => 10]);
    }
}
