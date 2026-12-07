<?php

declare(strict_types=1);

namespace App\View\Components\Home;

use App\Domain\Catalogue\Home\HomeBestSellers;
use Illuminate\Contracts\View\View;
use Illuminate\View\Component;

/** The "Best sellers" section of the home page (`<x-home.best-sellers />`): see HomeBestSellers. */
final class BestSellers extends Component
{
    public function __construct(private readonly HomeBestSellers $bestSellers) {}

    public function render(): View
    {
        return view('components.home.best-sellers', [
            'products' => $this->bestSellers->pick(),
        ]);
    }
}
