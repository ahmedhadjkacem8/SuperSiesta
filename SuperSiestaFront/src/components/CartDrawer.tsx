import { X, Minus, Plus, Trash2, ShoppingBag } from "lucide-react";
import { useCart } from "@/context/CartContext";
import { useNavigate } from "react-router-dom";
import { useLanguage } from "@/context/LanguageContext";
import { formatPrice } from "@/lib/utils";
import { getResponsiveImageUrl } from "@/utils/imageUtils";

export default function CartDrawer() {
  const { items, isOpen, closeCart, removeItem, updateQty, total } = useCart();
  const navigate = useNavigate();
  const { t } = useLanguage();

  if (!isOpen) return null;

  return (
    <>
      {/* Overlay */}
      <div
        className="fixed inset-0 z-50 bg-foreground/50 backdrop-blur-sm"
        onClick={closeCart}
      />

      {/* Drawer */}
      <aside className="fixed right-0 top-0 h-full w-full max-w-md z-50 bg-background shadow-2xl flex flex-col rtl:right-auto rtl:left-0">
        {/* Header */}
        <div className="flex items-center justify-between p-5 border-b border-border">
          <div className="flex items-center gap-2">
            <ShoppingBag className="w-5 h-5 text-primary" aria-hidden="true" />
            <h2 className="font-bold text-lg">{t.cart.myCart}</h2>
            <span className="bg-primary text-primary-foreground text-xs font-bold px-2 py-0.5 rounded-full">
              {items.length}
            </span>
          </div>
          <button onClick={closeCart} aria-label="Fermer le panier" className="flex min-h-11 min-w-11 items-center justify-center rounded-xl hover:bg-muted transition-colors">
            <X className="w-5 h-5" aria-hidden="true" />
          </button>
        </div>

        {/* Items */}
        <div className="flex-1 overflow-y-auto p-5 space-y-4">
          {items.length === 0 ? (
            <div className="text-center text-muted-foreground py-16">
              <ShoppingBag className="w-12 h-12 mx-auto mb-3 opacity-30" />
              <p>{t.cart.emptyCart}</p>
            </div>
          ) : (
            items.map((item) => (
              <div
                key={`${item.product.id}-${item.size.label}`}
                className="flex gap-3 bg-muted/50 rounded-2xl p-3"
              >
                <img
                  src={getResponsiveImageUrl(item.product.image, 192)}
                  alt={item.product.name}
                  width={80}
                  height={80}
                  loading="lazy"
                  decoding="async"
                  className="w-20 h-20 object-cover rounded-xl flex-shrink-0"
                />
                <div className="flex-1 min-w-0">
                  <p className="font-semibold text-sm truncate">{item.product.name}</p>
                  <p className="text-xs text-muted-foreground mb-2">{t.cart.size} {item.size.label}</p>
                  <div className="flex items-center gap-2">
                    <button
                      onClick={() =>
                        updateQty(item.product.id, item.size.label, item.quantity - 1)
                      }
                      aria-label={`Diminuer la quantité de ${item.product.name} (${item.size.label})`}
                      className="min-h-11 min-w-11 rounded-lg bg-background border border-border flex items-center justify-center hover:bg-primary hover:text-primary-foreground hover:border-primary transition-colors"
                    >
                      <Minus className="w-3 h-3" aria-hidden="true" />
                    </button>
                    <span className="text-sm font-bold w-6 text-center">{item.quantity}</span>
                    <button
                      onClick={() =>
                        updateQty(item.product.id, item.size.label, item.quantity + 1)
                      }
                      aria-label={`Augmenter la quantité de ${item.product.name} (${item.size.label})`}
                      className="min-h-11 min-w-11 rounded-lg bg-background border border-border flex items-center justify-center hover:bg-primary hover:text-primary-foreground hover:border-primary transition-colors"
                    >
                      <Plus className="w-3 h-3" aria-hidden="true" />
                    </button>
                  </div>
                </div>
                <div className="flex flex-col items-end justify-between">
                  <button
                    onClick={() => removeItem(item.product.id, item.size.label)}
                    aria-label={`Retirer ${item.product.name} (${item.size.label}) du panier`}
                    className="flex min-h-11 min-w-11 items-center justify-center text-muted-foreground hover:text-destructive transition-colors"
                  >
                    <Trash2 className="w-4 h-4" aria-hidden="true" />
                  </button>
                  <p className="font-bold text-sm text-primary">
                    {formatPrice(item.size.price * item.quantity)}
                  </p>
                </div>
              </div>
            ))
          )}
        </div>

        {/* Footer */}
        {items.length > 0 && (
          <div className="border-t border-border p-5 space-y-4">
            <div className="flex justify-between items-center">
              <span className="text-muted-foreground">{t.cart.total}</span>
              <span className="text-xl font-black text-primary">{formatPrice(total)}</span>
            </div>
            <div className="bg-accent text-accent-foreground text-xs text-center py-2 rounded-xl">
              {t.cart.codFree}
            </div>
            <button
              onClick={() => {
                closeCart();
                navigate("/commander");
              }}
              className="w-full bg-primary text-primary-foreground font-bold py-3.5 rounded-2xl hover:bg-primary/90 transition-colors text-sm"
            >
              {t.cart.orderNow}
            </button>
          </div>
        )}
      </aside>
    </>
  );
}
