<?php

namespace App\Controllers;

use App\Models\GenreModel;
use App\Models\MovieModel;
use App\Models\ShowtimeModel;

class Home extends BaseController
{
    public function index(): string
    {
        $movies     = new MovieModel();
        $nowShowing = $movies->catalogList(['status' => 'now_showing']);
        $comingSoon = $movies->catalogList(['status' => 'coming_soon']);

        $showtimeModel    = new ShowtimeModel();
        $showtimesByMovie = [];
        foreach ($nowShowing as $m) {
            $id = (int) ($m['id'] ?? 0);
            if ($id > 0) {
                $showtimesByMovie[$id] = $showtimeModel->upcomingForMovie($id);
            }
        }

        return view('home/index', [
            'title'            => 'CineVault',
            'nowShowing'       => $nowShowing,
            'comingSoon'       => $comingSoon,
            'genres'           => (new GenreModel())->orderBy('genre_name', 'ASC')->findAll(),
            'ageRatings'       => MovieModel::AGE_RATINGS,
            'showtimesByMovie' => $showtimesByMovie,
        ]);
    }
}
