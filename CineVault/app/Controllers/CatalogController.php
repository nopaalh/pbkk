<?php

namespace App\Controllers;

use App\Models\GenreModel;
use App\Models\MovieModel;
use App\Models\ShowtimeModel;
use App\Models\StudioModel;
use CodeIgniter\Exceptions\PageNotFoundException;

/**
 * Public catalog (FR-02): movie list/detail and studio list.
 * Only published movies (now_showing / coming_soon, not soft-deleted)
 * and active studios are shown.
 */
class CatalogController extends BaseController
{
    public function movies(): string
    {
        $filters = [
            'q'           => trim((string) $this->request->getGet('q')),
            'genre_id'    => (int) ($this->request->getGet('genre') ?? 0),
            'age_rating'  => (string) ($this->request->getGet('rating') ?? ''),
            'status'      => (string) ($this->request->getGet('status') ?? ''),
        ];

        $movieList        = (new MovieModel())->catalogList($filters);
        $showtimeModel    = new ShowtimeModel();
        $showtimesByMovie = [];
        foreach ($movieList as $m) {
            $id = (int) ($m['id'] ?? 0);
            if ($id > 0) {
                $showtimesByMovie[$id] = $showtimeModel->upcomingForMovie($id);
            }
        }

        return view('catalog/movies', [
            'title'            => 'Katalog Film',
            'movies'           => $movieList,
            'genres'           => (new GenreModel())->orderBy('genre_name', 'ASC')->findAll(),
            'ageRatings'       => MovieModel::AGE_RATINGS,
            'filters'          => $filters,
            'showtimesByMovie' => $showtimesByMovie,
        ]);
    }

    public function movie(string $slug): string
    {
        $movie = (new MovieModel())->findPublishedBySlug($slug);
        if ($movie === null) {
            throw PageNotFoundException::forPageNotFound('Film tidak ditemukan.');
        }

        return view('catalog/movie', [
            'title'     => (string) $movie['title'],
            'movie'     => $movie,
            'showtimes' => (new ShowtimeModel())->upcomingForMovie((int) $movie['id']),
        ]);
    }

    public function studios(): string
    {
        return view('catalog/studios', [
            'title'   => 'Studio',
            'studios' => (new StudioModel())->activeStudios(),
        ]);
    }

    /**
     * Poster image for a published movie, looked up by slug. The stored
     * poster filename is a server-generated basename; no client-supplied
     * path is ever accepted, and the content type comes from the actual
     * image type detected on disk.
     */
    public function poster(string $slug)
    {
        $movie = (new MovieModel())->findPublishedBySlug($slug);
        if ($movie === null || empty($movie['poster'])) {
            throw PageNotFoundException::forPageNotFound('Poster tidak ditemukan.');
        }

        $basename = basename((string) $movie['poster']);
        if ($basename !== (string) $movie['poster']) {
            throw PageNotFoundException::forPageNotFound('Poster tidak ditemukan.');
        }

        $path = WRITEPATH . 'uploads' . DIRECTORY_SEPARATOR . $basename;
        if (! is_file($path)) {
            throw PageNotFoundException::forPageNotFound('Poster tidak ditemukan.');
        }

        $info = @getimagesize($path);
        $mime = $info['mime'] ?? 'application/octet-stream';
        if (! str_starts_with((string) $mime, 'image/')) {
            throw PageNotFoundException::forPageNotFound('Poster tidak ditemukan.');
        }

        return $this->response->setContentType($mime)
            ->setHeader('Cache-Control', 'public, max-age=86400')
            ->setBody((string) file_get_contents($path));
    }
}
