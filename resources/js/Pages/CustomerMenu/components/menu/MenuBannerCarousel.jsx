import { useState, useEffect } from 'react';

export default function MenuBannerCarousel({ banners = [], onSelectBanner = null }) {
    const [currentIndex, setCurrentIndex] = useState(0);

    useEffect(() => {
        if (!banners || banners.length <= 1) return;
        const interval = setInterval(() => {
            setCurrentIndex((prev) => (prev + 1) % banners.length);
        }, 5500);
        return () => clearInterval(interval);
    }, [banners]);

    if (!banners || banners.length === 0) return null;

    const current = banners[currentIndex] || banners[0];
    const hasPrice = current?.price !== null && current?.price !== undefined && Number(current.price) > 0;
    const isClickable = Boolean(onSelectBanner && current?.product_id);

    return (
        <div className="px-4 mt-3 mb-2">
            <div
                className={`relative rounded-2xl overflow-hidden shadow-xl border border-white/10 aspect-[16/8] sm:aspect-[21/9] bg-zinc-950 group ${
                    isClickable ? 'cursor-pointer' : ''
                }`}
                onClick={() => {
                    if (isClickable) {
                        onSelectBanner(current);
                    }
                }}
            >
                <img
                    src={current.image_url}
                    alt={current.title}
                    width={1200}
                    height={540}
                    decoding="async"
                    fetchPriority="high"
                    className="w-full h-full object-cover object-right transition-transform duration-700 group-hover:scale-105"
                />

                {/* Editorial left-to-right + bottom vignette for crisp text readability while keeping the dish bright on the right */}
                <div className="absolute inset-0 bg-gradient-to-r from-black/90 via-black/55 to-black/10" />
                <div className="absolute inset-0 bg-gradient-to-t from-black/75 via-transparent to-transparent" />

                <div className="absolute inset-0 p-4 sm:p-6 md:p-7 flex flex-col justify-between">
                    <div className="max-w-[74%] sm:max-w-[60%] space-y-1.5 sm:space-y-2">
                        <span className="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[10px] sm:text-[11px] font-black uppercase tracking-wider bg-amber-400 text-zinc-950 shadow-sm">
                            {current.badge_text || 'Destaque da Casa'}
                        </span>

                        <h3 className="text-sm sm:text-xl md:text-2xl font-black text-white leading-tight line-clamp-2 drop-shadow-md">
                            {current.title}
                        </h3>

                        {current.subtitle && (
                            <p className="hidden sm:block text-xs md:text-sm text-white/85 leading-snug line-clamp-2 max-w-md drop-shadow-xs">
                                {current.subtitle}
                            </p>
                        )}
                    </div>

                    <div className="flex items-center gap-2 sm:gap-3 flex-wrap">
                        {hasPrice && (
                            <span className="px-3 py-1 sm:py-1.5 rounded-xl bg-black/70 backdrop-blur-md font-black text-xs sm:text-base text-amber-300 border border-amber-400/35 shadow-md">
                                R$ {Number(current.price).toFixed(2).replace('.', ',')}
                            </span>
                        )}

                        {isClickable && (
                            <span className="px-3 py-1 sm:px-4 sm:py-1.5 rounded-xl bg-amber-400 group-hover:bg-amber-300 text-zinc-950 font-black text-[11px] sm:text-xs inline-flex items-center gap-1 shadow-md transition-colors">
                                Pedir agora
                                <span aria-hidden="true">→</span>
                            </span>
                        )}
                    </div>
                </div>

                {/* Carousel indicators */}
                {banners.length > 1 && (
                    <div className="absolute bottom-3 right-4 flex items-center gap-1.5 z-10">
                        {banners.map((_, idx) => (
                            <button
                                key={idx}
                                type="button"
                                onClick={(e) => {
                                    e.stopPropagation();
                                    setCurrentIndex(idx);
                                }}
                                className={`h-2 rounded-full transition-all cursor-pointer ${
                                    idx === currentIndex
                                        ? 'bg-amber-400 w-5'
                                        : 'bg-white/50 hover:bg-white w-2'
                                }`}
                                aria-label={`Ir para banner ${idx + 1}`}
                            />
                        ))}
                    </div>
                )}
            </div>
        </div>
    );
}
