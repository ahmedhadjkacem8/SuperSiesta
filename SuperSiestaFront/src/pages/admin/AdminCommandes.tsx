import { useEffect, useState } from "react";
import AdminLayout from "@/components/admin/AdminLayout";
import { OrderDetailPanel } from "@/components/admin/OrderDetailPanel";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from "@/components/ui/table";
import { Dialog, DialogContent, DialogHeader, DialogTitle } from "@/components/ui/dialog";
import { Badge } from "@/components/ui/badge";
import { Search, Eye, XCircle, Clock, CheckCircle, Truck, Receipt, Navigation, Loader2, RefreshCw, Package, Plus, Calendar } from "lucide-react";
import { toast } from "sonner";
import { api } from "@/lib/apiClient";
import { confirmDelete } from "@/lib/swal";
import { formatPrice } from "@/lib/utils";
import { useOrders, type Order } from "@/hooks/useOrders";
import { AdminCreateOrderDialog } from "@/components/admin/AdminCreateOrderDialog";

// Local Order interface removed, using the one from useOrders

const STATUSES = [
  { value: "en_attente", label: "En attente", icon: Clock, color: "bg-amber-100 text-amber-800" },
  { value: "accepté", label: "Acceptée", icon: CheckCircle, color: "bg-blue-100 text-blue-800" },
  { value: "annulée", label: "Annulée", icon: XCircle, color: "bg-red-100 text-red-800" },
];

export default function AdminCommandes() {
  const [search, setSearch] = useState("");
  const [debouncedSearch, setDebouncedSearch] = useState("");
  const [filterStatus, setFilterStatus] = useState("");
  const [selectedOrder, setSelectedOrder] = useState<Order | null>(null);
  const [detailDialogOpen, setDetailDialogOpen] = useState(false);
  const [createDialogOpen, setCreateDialogOpen] = useState(false);
  const [perPage, setPerPage] = useState<number>(25);
  const [page, setPage] = useState(1);
  const { orders, loading, error, fetchOrders, updateOrderStatus, pagination } = useOrders({
    adminEndpoint: true,
    page,
    perPage,
    status: filterStatus,
    search: debouncedSearch,
    raw: true,
  });
  const isLoading = loading || search.trim() !== debouncedSearch;

  const getStatusInfo = (s: string) => STATUSES.find((st) => st.value === s) || STATUSES[0];

  useEffect(() => {
    const timeout = window.setTimeout(() => {
      setDebouncedSearch(search.trim());
      setPage(1);
    }, 400);
    return () => window.clearTimeout(timeout);
  }, [search]);

  const updateSearch = (value: string) => {
    setSearch(value);
  };

  const updateStatusFilter = (status: string) => {
    setFilterStatus(status);
    setPage(1);
  };

  const viewDetail = (o: Order) => {
    setSelectedOrder(o);
    setDetailDialogOpen(true);
  };

  const downloadInvoice = async (invoiceId: string) => {
    try {
      const baseUrl = (import.meta.env.VITE_API_URL || import.meta.env.VITE_API_BASE_URL || '/api').replace(/\/$/, '');
      const response = await fetch(`${baseUrl}/invoices/${invoiceId}/preview`, {
        headers: {
          'Authorization': `Bearer ${localStorage.getItem('auth_token') || ''}`,
        },
      });
      
      if (!response.ok) throw new Error('Impossible de télécharger la facture');
      
      const blob = await response.blob();
      const url = window.URL.createObjectURL(blob);
      const a = document.createElement('a');
      a.href = url;
      a.download = `facture-${invoiceId}.pdf`;
      document.body.appendChild(a);
      a.click();
      window.URL.revokeObjectURL(url);
      document.body.removeChild(a);
      toast.success("Facture téléchargée");
    } catch (err: unknown) {
      toast.error(err instanceof Error ? err.message : "Erreur lors du téléchargement");
    }
  };

  const deleteOrder = async (o: Order) => {
    if (!await confirmDelete(`Supprimer la commande ${o.order_number} ?`, "Cette action est irréversible.")) return;
    try {
      await api.delete(`/orders/${o.id}`);
      toast.success("Commande supprimée");
      fetchOrders();
    } catch (err: unknown) {
      toast.error(err instanceof Error ? err.message : "Erreur lors de la suppression");
    }
  };

  return (
    <AdminLayout>
      <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between mb-6">
        <h1 className="text-2xl font-bold">Commandes</h1>
        <div className="flex flex-wrap items-center gap-2 sm:gap-3">
          <Button
            variant="outline"
            size="sm"
            onClick={() => fetchOrders()}
            disabled={isLoading}
            className="gap-2"
          >
            <RefreshCw className={`w-4 h-4 ${isLoading ? 'animate-spin' : ''}`} />
            Rafraîchir
          </Button>
          <Button
            size="sm"
            onClick={() => setCreateDialogOpen(true)}
            className="gap-2 bg-primary hover:bg-primary/90 sm:h-10 sm:px-4"
          >
            <Plus className="w-4 h-4" />
            Créer une commande
          </Button>
          <Badge variant="outline">{pagination?.total ?? orders.length} commande{(pagination?.total ?? orders.length) > 1 ? "s" : ""}</Badge>
        </div>
      </div>
      {error && (
        <div role="alert" className="mb-4 rounded-lg border border-destructive/30 bg-destructive/5 px-4 py-3 text-sm text-destructive">
          Impossible de charger les commandes : {error}
        </div>
      )}
      <div className="flex flex-wrap items-center justify-between gap-3 mb-4">
        <label className="flex items-center gap-2 rounded-2xl border border-border bg-background px-4 py-2 text-sm shadow-sm shadow-slate-900/5">
          <span className="text-sm text-muted-foreground">Afficher</span>
          <select value={perPage} onChange={(e) => { setPerPage(Number(e.target.value)); setPage(1); }} className="bg-transparent text-sm font-semibold outline-none appearance-none pr-8">
            <option value={25}>25</option>
            <option value={50}>50</option>
            <option value={100}>100</option>
          </select>
          <span className="text-sm text-muted-foreground">/ page</span>
        </label>
        <div className="text-sm text-muted-foreground">Page {pagination ? pagination.current_page : page} sur {pagination ? pagination.last_page : '-'}</div>
      </div>

      <div className="flex flex-wrap gap-3 mb-4">
        <div className="relative flex-1 min-w-[200px]">
          <Search className="absolute left-3 top-1/2 -translate-y-1/2 w-4 h-4 text-muted-foreground" />
          <Input 
            type="search"
            placeholder="Rechercher par n° commande, nom, email ou téléphone"
            value={search} 
            onChange={(e) => updateSearch(e.target.value)}
            onKeyDown={(e) => {
              if (e.key === "Enter") e.preventDefault();
            }}
            className="pl-9" 
          />
        </div>
        <div className="flex flex-wrap gap-1">
          <button 
            onClick={() => updateStatusFilter("")}
            className={`px-3 py-1.5 rounded-full text-xs font-medium border transition-all ${
              !filterStatus ? "bg-primary text-primary-foreground border-primary" : "bg-muted/50 text-muted-foreground border-border hover:bg-accent"
            }`}
          >
            Tous ({orders.length})
          </button>
          {STATUSES.map((s) => {
            const count = orders.reduce((total, order) => total + Number(order.status === s.value), 0);
            return (
              <button 
                key={s.value} 
                onClick={() => updateStatusFilter(filterStatus === s.value ? "" : s.value)}
                className={`px-3 py-1.5 rounded-full text-xs font-medium border transition-all ${
                  filterStatus === s.value 
                    ? s.color + " border-transparent" 
                    : "bg-muted/50 text-muted-foreground border-border hover:bg-accent"
                }`}
              >
                {s.label} ({count})
              </button>
            );
          })}
        </div>
      </div>

      {/* Loading state */}
      {isLoading && (
        <div className="flex items-center justify-center py-12">
          <Loader2 className="w-6 h-6 animate-spin text-muted-foreground" />
        </div>
      )}

      {/* Table */}
      {!isLoading && (
        <div className="bg-card rounded-lg border border-border overflow-hidden">
          <Table>
            <TableHeader>
              <TableRow className="bg-muted/50">
                <TableHead className="font-bold">N° Commande</TableHead>
                <TableHead className="font-bold">Client</TableHead>
                <TableHead className="font-bold">Ville</TableHead>
                <TableHead className="font-bold text-right">Total</TableHead>
                <TableHead className="font-bold text-center">Statut</TableHead>
                <TableHead className="font-bold">Date</TableHead>
                <TableHead className="font-bold text-right">Actions</TableHead>
              </TableRow>
            </TableHeader>
            <TableBody>
              {orders.length === 0 && (
                <TableRow>
                  <TableCell colSpan={7} className="text-center text-muted-foreground py-12">
                    <Package className="w-12 h-12 mx-auto mb-4 opacity-10" />
                    Aucune commande trouvée
                  </TableCell>
                </TableRow>
              )}
              {orders.map((o) => {
                const si = getStatusInfo(o.status);
                const StatusIcon = si.icon;
                return (
                  <TableRow key={o.id} className="hover:bg-accent/30 transition-colors">
                    <TableCell className="font-mono text-xs font-black text-primary uppercase">
                      #{o.order_number}
                    </TableCell>
                    <TableCell>
                      <div className="flex flex-col">
                        <div className="flex items-center gap-2">
                          <p className="font-bold text-sm">{o.full_name}</p>
                          {o.user_id ? (
                            <Badge variant="secondary" className="text-[9px] h-3.5 px-1 bg-blue-50 text-blue-700 border-blue-200">CLIENT</Badge>
                          ) : (
                            <Badge variant="outline" className="text-[9px] h-3.5 px-1 text-muted-foreground border-dashed">ANONYME</Badge>
                          )}
                        </div>
                        <p className="text-[11px] text-muted-foreground">
                          {o.phone}
                          {o.phone2 && <span className="ml-1 opacity-70">/ {o.phone2}</span>}
                        </p>
                      </div>
                    </TableCell>
                    <TableCell className="text-xs font-medium">{o.city}</TableCell>
                    <TableCell className="font-black text-sm text-right text-primary">
                      {formatPrice(o.total)}
                    </TableCell>
                    <TableCell className="text-center">
                      <div className="inline-flex items-center gap-1">
                        <div className="group relative">
                          <button 
                            className={`flex items-center gap-1.5 px-2 py-1 rounded-full text-[10px] font-black uppercase transition-all border ${si.color} hover:brightness-95`}
                            onClick={async (e) => {
                              e.stopPropagation();
                              const currentIndex = STATUSES.findIndex(s => s.value === o.status);
                              const nextIndex = (currentIndex + 1) % (STATUSES.length - 1);
                              const newStatus = STATUSES[nextIndex].value;
                              
                              toast.promise(updateOrderStatus(o.id, newStatus), {
                                loading: 'Mise à jour...',
                                success: 'Statut mis à jour',
                                error: 'Erreur lors de la mise à jour'
                              });
                            }}
                            title="Cliquer pour changer rapidement de statut"
                          >
                            <StatusIcon className="w-3 h-3" />
                            {si.label}
                          </button>
                        </div>
                      </div>
                    </TableCell>
                    <TableCell className="whitespace-nowrap">
                      <div className="flex flex-col gap-1">
                        <div className="flex items-center gap-1.5 text-xs font-black text-foreground">
                          <Calendar className="w-3.5 h-3.5 text-muted-foreground/80" />
                          <span>{new Date(o.created_at).toLocaleDateString("fr-FR", { day: '2-digit', month: '2-digit', year: 'numeric' })}</span>
                        </div>
                        <div className="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-xs font-black bg-gradient-to-r from-primary/15 via-primary/10 to-primary/5 text-primary border border-primary/30 shadow-sm w-fit tracking-wide">
                          <Clock className="w-3 h-3 text-primary shrink-0" />
                          <span>{new Date(o.created_at).toLocaleTimeString("fr-FR", { hour: '2-digit', minute: '2-digit' })}</span>
                        </div>
                      </div>
                    </TableCell>
                    <TableCell className="text-right">
                      <div className="flex justify-end gap-1">
                        <Button 
                          variant="ghost" 
                          size="icon" 
                          className="h-8 w-8 text-primary hover:bg-primary/10"
                          onClick={() => viewDetail(o)} 
                          title="Détails complets"
                        >
                          <Eye className="w-4 h-4" />
                        </Button>
                        
                        {/* Invoice button removed as requested */}



                        <Button 
                          variant="ghost" 
                          size="icon" 
                          className="h-8 w-8 text-destructive hover:bg-destructive/10"
                          onClick={() => deleteOrder(o)} 
                          title="Supprimer"
                        >
                          <XCircle className="w-4 h-4" />
                        </Button>
                      </div>
                    </TableCell>
                  </TableRow>
                );
              })}
            </TableBody>
          </Table>
        </div>
      )}

      {pagination && !isLoading && (
        <div className="mt-4 flex flex-wrap items-center justify-between gap-2 px-2 py-3 rounded-b-lg border border-t-0 border-border bg-background">
          <div className="text-sm text-muted-foreground">Affichage {pagination.from} - {pagination.to} sur {pagination.total}</div>
          <div className="flex items-center gap-2">
            <button
              type="button"
              disabled={pagination.current_page <= 1}
              onClick={() => setPage((current) => Math.max(1, current - 1))}
              className="rounded border border-border bg-background px-3 py-1 text-sm transition hover:bg-muted/10 disabled:cursor-not-allowed disabled:opacity-50"
            >Précédent</button>
            <span className="text-sm text-muted-foreground">Page {pagination.current_page} / {pagination.last_page}</span>
            <button
              type="button"
              disabled={pagination.current_page >= pagination.last_page}
              onClick={() => setPage((current) => Math.min(pagination.last_page, current + 1))}
              className="rounded border border-border bg-background px-3 py-1 text-sm transition hover:bg-muted/10 disabled:cursor-not-allowed disabled:opacity-50"
            >Suivant</button>
          </div>
        </div>
      )}

      {/* Create Order Dialog */}
      <AdminCreateOrderDialog 
        open={createDialogOpen}
        onOpenChange={setCreateDialogOpen}
        onSuccess={() => fetchOrders()}
      />

      {/* Detail Dialog with new component */}
      <Dialog open={detailDialogOpen} onOpenChange={(open) => {
        if (!open) {
          setSelectedOrder(null);
          setDetailDialogOpen(false);
        }
      }}>
        <DialogContent className="max-w-5xl max-h-[95vh] overflow-y-auto">
          <DialogHeader>
            <DialogTitle>
              {selectedOrder && `Commande ${selectedOrder.order_number}`}
            </DialogTitle>
          </DialogHeader>
          {selectedOrder && (
            <OrderDetailPanel 
              orderId={selectedOrder.id}
              onClose={() => setDetailDialogOpen(false)}
              onRefresh={() => fetchOrders()}
            />
          )}
        </DialogContent>
      </Dialog>
    </AdminLayout>
  );
}
