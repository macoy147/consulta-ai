@php($tour = config('page-tour'))
<section class="landing-section page-tour" id="walkthrough" aria-labelledby="tour-title">
    <div class="landing-section-heading">
        <span class="eyebrow">EXPLORE THE WORKSPACE</span>
        <h2 id="tour-title">Every page, with a clear purpose.</h2>
        <p>Choose a role and a page to see the workspace and learn what you can do there. These screenshots use fictional demonstration records.</p>
    </div>
    <div class="tour-role-picker" aria-label="Choose a workspace" hidden>
        @foreach($tour as $role => $group)
            <button type="button" class="tour-role-button" data-tour-role-button="{{ $role }}" aria-pressed="{{ $loop->first ? 'true' : 'false' }}" aria-controls="tour-group-{{ $role }}">{{ $group['label'] }}<span>{{ count($group['pages']) }}</span></button>
        @endforeach
    </div>
    @foreach($tour as $role => $group)
    <section class="tour-group" data-tour-group="{{ $role }}" id="tour-group-{{ $role }}" aria-labelledby="tour-heading-{{ $role }}">
        <div class="tour-group-heading"><h3 id="tour-heading-{{ $role }}">{{ $group['label'] }}</h3><p>{{ $group['description'] }}</p></div>
        <div class="tour-browser">
            <nav class="tour-page-picker" aria-label="{{ $group['label'] }} pages" hidden>
                @foreach($group['pages'] as $key => $page)
                <button type="button" data-tour-page-button="{{ $role }}-{{ $key }}" aria-pressed="{{ $loop->first ? 'true' : 'false' }}" aria-controls="tour-page-{{ $role }}-{{ $key }}"><span>{{ str_pad((string) $loop->iteration, 2, '0', STR_PAD_LEFT) }}</span>{{ $page['title'] }}</button>
                @endforeach
            </nav>
            <div class="tour-gallery">
                @foreach($group['pages'] as $key => $page)
                <figure class="tour-page" id="tour-page-{{ $role }}-{{ $key }}" data-tour-page="{{ $role }}-{{ $key }}">
                    <a class="tour-image-link" href="{{ asset('images/page-tour/'.($page['image'] ?? $role.'-'.$key.'.jpg')) }}" target="_blank" rel="noopener" data-tour-zoom aria-label="Enlarge {{ $group['label'] }}: {{ $page['title'] }} screenshot">
                        <div class="tour-window-bar" aria-hidden="true"><span class="tour-window-dots"><i></i><i></i><i></i></span><span>CONSULTA.AI / {{ $group['label'] }}</span><span>↗</span></div>
                        <img src="{{ asset('images/page-tour/'.($page['image'] ?? $role.'-'.$key.'.jpg')) }}" width="1440" height="{{ $page['height'] ?? 1000 }}" loading="lazy" decoding="async" alt="{{ $group['label'] }} — {{ $page['title'] }} page with fictional sample records">
                    </a>
                    <figcaption>
                        <div class="tour-caption-heading"><h4>{{ $page['title'] }}</h4>@isset($page['status'])<span class="wip-badge">{{ $page['status'] }}</span>@endisset</div>
                        <p>{{ $page['description'] }}</p>
                        <span class="tour-position">{{ $loop->iteration }} / {{ $loop->count }} pages · Select the screenshot to enlarge</span>
                    </figcaption>
                </figure>
                @endforeach
                <div class="tour-pagination" hidden><button type="button" data-tour-prev aria-label="Previous page screenshot">← Previous</button><span class="tour-live-position" role="status" aria-live="polite"></span><button type="button" data-tour-next aria-label="Next page screenshot">Next →</button></div>
            </div>
        </div>
    </section>
    @endforeach
    <dialog id="tour-lightbox" aria-labelledby="tour-lightbox-title">
        <div class="tour-lightbox-heading"><h2 id="tour-lightbox-title">Page preview</h2><form method="dialog"><button class="btn btn-outline-charcoal" aria-label="Close screenshot">Close ×</button></form></div>
        <div class="tour-lightbox-image"><img alt="" width="1440" height="1000"></div>
    </dialog>
</section>
