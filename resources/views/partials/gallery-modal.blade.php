<div id="gallery-modal" data-gallery-modal aria-hidden="true" role="dialog" aria-modal="true" aria-label="Pratinjau Foto Galeri" class="fixed inset-0 z-[60] hidden items-center justify-center bg-navy-950/80 p-4 backdrop-blur-md">
    <button type="button" data-gallery-close aria-label="Tutup foto" class="fixed right-5 top-5 z-10 flex size-11 cursor-pointer items-center justify-center rounded-full border border-white/20 bg-navy-900/90 text-white transition hover:border-gold hover:text-gold">
        <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
            <path d="M18 6 6 18M6 6l12 12"/>
        </svg>
    </button>
    <figure class="flex max-h-full w-full max-w-5xl flex-col items-center">
        <img data-gallery-img alt="" referrerpolicy="no-referrer" class="min-h-[120px] max-h-[75vh] w-auto max-w-full rounded-2xl bg-navy-900/60 object-contain shadow-2xl ring-1 ring-white/15">
        <video data-gallery-video controls playsinline preload="metadata" class="hidden max-h-[75vh] w-auto max-w-full rounded-2xl bg-black shadow-2xl ring-1 ring-white/15"></video>
        <figcaption class="w-full max-w-2xl px-2 pt-4 text-center">
            <p data-gallery-title class="font-oswald text-lg font-bold uppercase tracking-wide text-white md:text-xl"></p>
            <p data-gallery-caption class="pt-1 text-sm leading-relaxed text-white/60"></p>
        </figcaption>
    </figure>
</div>

