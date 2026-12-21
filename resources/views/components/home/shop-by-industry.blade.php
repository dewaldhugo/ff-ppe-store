{{--
    The "Shop by industry" tiles on the home page. Usage: <x-home.shop-by-industry />

    - The tiles come from config/homepage.php ('industries'); each links to the search filtered by its industry value(s),
      /search?industry[]=Construction. The pictures are 1:1 squares in public/images/industries ({slug}-432.webp and -864.webp,
      graded by tools/grade_industry_images.py).
    - Each tile is a square: the photo starts 5% zoomed in and a label covers the bottom 20%. With a real pointer, hover
      or keyboard focus slides the label away and zooms the photo a little further (resources/css/shop-by-industry.css).
      The heading is the page's, outside this component.
    - The picture is decoration: the label inside the link is the link's name.
--}}
@props([
    'tiles' => config('homepage.industries', []),
])

@php($dir = 'images/industries')

@if ($tiles !== [])
    <section {{ $attributes->class('sbi') }} aria-label="Industries we supply" data-shop-by-industry>
        <ul role="list" class="sbi__grid">
            @foreach ($tiles as $tile)
                <li data-industry-tile>
                    <a class="sbi__link" href="{{ route('search', ['industry' => $tile['industries']]) }}" data-industry-link>
                        <span class="sbi__photo">
                            <img
                                src="{{ asset("{$dir}/{$tile['slug']}-432.webp") }}"
                                srcset="{{ asset("{$dir}/{$tile['slug']}-432.webp") }} 432w, {{ asset("{$dir}/{$tile['slug']}-864.webp") }} 864w"
                                sizes="(min-width: 1240px) 200px, (min-width: 1200px) 16vw, (min-width: 900px) 25vw, (min-width: 600px) 33vw, 50vw"
                                width="864"
                                height="864"
                                alt=""
                                loading="lazy"
                                decoding="async"
                            >
                        </span>
                        <span class="sbi__label">{{ $tile['label'] }}</span>
                    </a>
                </li>
            @endforeach
        </ul>
    </section>
@endif
