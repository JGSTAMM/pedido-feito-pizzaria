export function PedidoFeitoMark({
    size = 'md',
    showWordmark = true,
    lightWordmark = false,
    className = '',
}) {
    const iconSizes = {
        xs: 'w-6 h-6 rounded-md',
        sm: 'w-7 h-7 rounded-lg',
        md: 'w-9 h-9 rounded-xl',
        lg: 'w-12 h-12 rounded-2xl',
    };

    const textSizes = {
        xs: 'text-xs',
        sm: 'text-sm',
        md: 'text-base sm:text-lg',
        lg: 'text-xl sm:text-2xl',
    };

    return (
        <span className={`inline-flex items-center gap-2 shrink-0 ${className}`}>
            <img
                src="/images/brand/mascot-icon.webp"
                width="48"
                height="48"
                decoding="async"
                alt="Ícone oficial do mascote PEDIDO-FEITO"
                className={`${iconSizes[size] || iconSizes.md} object-cover shadow-sm ring-1 ring-purple-400/30 shrink-0 transition-transform duration-300 hover:scale-105 hover:-rotate-3`}
            />
            {showWordmark && (
                <span
                    className={`font-black tracking-[-0.03em] uppercase leading-none ${textSizes[size] || textSizes.md} ${
                        lightWordmark ? 'text-white' : 'text-black dark:text-white'
                    }`}
                >
                    PEDIDO<span className="text-[#7C3AED] mx-[1px]">-</span>FEITO
                </span>
            )}
        </span>
    );
}

export default PedidoFeitoMark;
