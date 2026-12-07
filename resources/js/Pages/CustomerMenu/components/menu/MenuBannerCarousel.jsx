import { useState, useEffect } from 'react';

export default function MenuBannerCarousel({ banners = [], onSelectBanner = null }) {
    const [currentIndex, setCurrentIndex] = useState(0);

    useEffect(() => {
        if (!banners || banners.length <= 1) return;
        const interval = setInterval(() => {
            setCurrentIndex((prev) => (prev + 1) % banners.length);
        }, 5000);
        return () => clearInterval(interval);
    }, [banners]);

    if (!banners || banners.length === 0) return null;

    const current = banners[currentIndex] || banners[0];

    return (
        <div className="px-4 mt-3 mb-1">
            <div
                className={`relative rounded-2xl overflow-hidden shadow-lg border border-border-subtle aspect-[21/9] sm:aspect-[24/9] bg-zinc-950 group ${
                    onSelectBanner && current?.product_id ? 'cursor-pointer' : ''
                }`}
                onClick={() => {
                    if (onSelectBanner && current?.product_id) {
                        onSelectBanner(current);
                    }
                }}
            >
                <img
                    src={current.image_url}
                    alt={current.title}
                    className="w-full h-full object-cover transition-transform duration-500 group-hover:scale-105"
                />

                {/* Overlay gradient */}
                <div className="absolute inset-0 bg-gradient-to-t from-black/80 via-transparent to-transparent flex flex-col justify-end p-3 sm:p-4">
                    <div className="flex items-center justify-between">
                        <div>
                            <span className="px-2 py-0.5 rounded text-[10px] font-black uppercase bg-amber-500 text-zinc-950 shadow-xs">
                                {current.badge_text || 'Destaque'}
                            </span>
                            <h3 className="text-sm sm:text-base font-extrabold text-white mt-1 drop-shadow-sm truncate">
                                {current.title}
                            </h3>
                        </div>

                        {current.price && (
                            <span className="px-2.5 py-1 rounded-lg bg-black/70 backdrop-blur-xs font-black text-xs sm:text-sm text-amber-400 border border-amber-500/30">
                                R$ {Number(current.price).toFixed(2).replace('.', ',')}
                            </span>
                        )}
                    </div>
                </div>

                {/* Carousel indicators */}
                {banners.length > 1 && (
                    <div className="absolute bottom-2 right-3 flex items-center gap-1.5">
                        {banners.map((_, idx) => (
                            <button
                                key={idx}
                                type="button"
                                onClick={(e) => {
                                    e.stopPropagation();
                                    setCurrentIndex(idx);
                                }}
                                className={`w-2 h-2 rounded-full transition-all cursor-pointer ${
                                    idx === currentIndex
                                        ? 'bg-amber-400 w-4'
                                        : 'bg-white/50 hover:bg-white'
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
