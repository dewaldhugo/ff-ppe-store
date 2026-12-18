{{--
    The "Shop by industry" tiles on the home page. Usage: <x-home.shop-by-industry />

    - The tiles come from config/homepage.php ('industries'); each links to the search filtered by its industry value(s),
      /search?industry[]=Construction. The pictures are 4:5 portraits in public/images/industries ({slug}-432.webp and -864.webp).
    - A tile shows the top of its picture as a square. With a real pointer, hover or keyboard focus reveals the whole figure
      and the tiles below it in the same column slide down to make room (resources/css/shop-by-industry.css). Touch
      screens keep the square. The heading is the page's, outside this component.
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
                <li class="sbi__tile" data-industry-tile>
                    <a class="sbi__link" href="{{ route('search', ['industry' => $tile['industries']]) }}" data-industry-link>
                        <span class="sbi__media">
                            <span class="sbi__inner">
                                <img
                                    src="{{ asset("{$dir}/{$tile['slug']}-432.webp") }}"
                                    srcset="{{ asset("{$dir}/{$tile['slug']}-432.webp") }} 432w, {{ asset("{$dir}/{$tile['slug']}-864.webp") }} 864w"
                                    sizes="(min-width: 1280px) 300px, (min-width: 1024px) 25vw, (min-width: 640px) 33vw, 50vw"
                                    width="864"
                                    height="1080"
                                    alt=""
                                    loading="lazy"
                                    decoding="async"
                                >
                                <span class="sbi__label">{{ $tile['label'] }}</span>
                            </span>
                        </span>
                    </a>
                </li>
            @endforeach
        </ul>
    </section>
@endif
