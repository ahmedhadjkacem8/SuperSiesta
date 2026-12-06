import { type ReactNode, useEffect, useMemo, useState } from "react";
import { useQueryClient } from "@tanstack/react-query";
import { Check, Eye, History, Loader2, Plus, RotateCcw, Save, Send, Settings2 } from "lucide-react";
import AdminLayout from "@/components/admin/AdminLayout";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { api } from "@/lib/apiClient";
import { HOME_SEO_CONTENT_QUERY_KEY } from "@/hooks/useHomeSeoContent";
import { toast } from "sonner";

interface HomeSeoPageFields {
  meta_title: string;
  meta_description: string;
  faq_title: string;
  medico_product_slug: string;
}

interface HomeSeoBlockFields {
  id?: number;
  block_key: string;
  position: number;
  title: string;
  body: string;
  cta_label: string;
  cta_url: string;
  enabled: boolean;
  requires_variables: string[];
}

interface HomeSeoFaqFields {
  id?: number;
  position: number;
  question: string;
  answer: string;
  enabled: boolean;
  requires_variables: string[];
}

interface HomeSeoEditor {
  version: number;
  page: HomeSeoPageFields;
  blocks: HomeSeoBlockFields[];
  faqs: HomeSeoFaqFields[];
}

interface HomeSeoRevision {
  id: number;
  subject_type: string;
  subject_id: number | null;
  action: string;
  batch_id: string | null;
  label: string;
  old_value: Record<string, unknown> | null;
  new_value: Record<string, unknown> | null;
  created_at: string;
  user?: { name: string; email: string };
}

interface HomeSeoHistoryOperation {
  id: string;
  batch_id: string | null;
  action: string | null;
  created_at: string;
  user?: { name: string; email: string };
  items: HomeSeoRevision[];
}

interface HomeSeoHistory {
  operations: HomeSeoHistoryOperation[];
  pagination: {
    current_page: number;
    per_page: number;
    total: number;
    last_page: number;
  };
}

interface HomeSeoHistoryFilters {
  action: string;
  type: string;
  date_from: string;
  date_to: string;
}

interface HomeSeoAdminData {
  editor: HomeSeoEditor;
  has_draft: boolean;
  flags: { value: boolean; updated_at: string | null; updated_by: number | null } | null;
  products: Array<{ name: string; slug: string; gamme: string | null }>;
}

const blockLabels: Record<string, string> = {
  presentation: "Présentation (H1)",
  guide: "Guide de choix",
  prices: "Prix et offres",
  medico: "Gamme ortho-médicale",
  brand: "Marque",
  showrooms: "Showrooms",
};

const actionLabels: Record<string, string> = {
  draft_saved: "Brouillon enregistré",
  published: "Publication",
  restored: "Restauration vers brouillon",
  flag_updated: "Réglage modifié",
};

const fieldLabels: Record<string, string> = {
  meta_title: "Titre meta",
  meta_description: "Description meta",
  faq_title: "Titre de la FAQ",
  medico_product_slug: "Produit du bloc ortho-médical",
  position: "Position",
  title: "Titre",
  body: "Texte",
  cta_label: "Libellé du lien",
  cta_url: "Lien",
  enabled: "Activé",
  requires_variables: "Variables requises",
  question: "Question",
  answer: "Réponse",
  value: "Valeur",
};

const actionStyles: Record<string, string> = {
  draft_saved: "border-sky-500/30 bg-sky-500/10 text-sky-800",
  published: "border-emerald-500/50 bg-emerald-500/15 text-emerald-900 ring-1 ring-emerald-500/20",
  restored: "border-violet-500/30 bg-violet-500/10 text-violet-800",
  flag_updated: "border-slate-400/40 bg-slate-500/10 text-slate-700",
};

export default function AdminHomeSeo({ embedded = false }: { embedded?: boolean } = {}) {
  const queryClient = useQueryClient();
  const [data, setData] = useState<HomeSeoAdminData | null>(null);
  const [editor, setEditor] = useState<HomeSeoEditor | null>(null);
  const [history, setHistory] = useState<HomeSeoHistory | null>(null);
  const [historyFilters, setHistoryFilters] = useState<HomeSeoHistoryFilters>({
    action: "",
    type: "",
    date_from: "",
    date_to: "",
  });
  const [historyLoading, setHistoryLoading] = useState(false);
  const [preview, setPreview] = useState<Record<string, any> | null>(null);
  const [previewFingerprint, setPreviewFingerprint] = useState("");
  const [loading, setLoading] = useState(true);
  const [saving, setSaving] = useState(false);
  const [flagValue, setFlagValue] = useState(false);
  const editorFingerprint = useMemo(() => JSON.stringify(editor), [editor]);
  const selectedMedicoProduct = data?.products.find(
    (product) => product.slug === editor?.page.medico_product_slug
  );
  const withLayout = (content: ReactNode) => embedded ? content : <AdminLayout>{content}</AdminLayout>;

  const loadHistory = async (filters = historyFilters, page = 1) => {
    setHistoryLoading(true);
    try {
      const params = new URLSearchParams({ page: String(page), per_page: "10" });
      Object.entries(filters).forEach(([key, value]) => {
        if (value) params.set(key, value);
      });
      const result = await api.get<HomeSeoHistory>(`/admin/seo/home-content/history?${params.toString()}`);
      setHistory(result);
    } catch (error) {
      toast.error(error instanceof Error ? error.message : "Impossible de charger l’historique SEO.");
    } finally {
      setHistoryLoading(false);
    }
  };

  const load = async () => {
    try {
      const result = await api.get<HomeSeoAdminData>("/admin/seo/home-content");
      setData(result);
      setEditor(result.editor);
      setFlagValue(Boolean(result.flags?.value));
      setPreview(null);
      setPreviewFingerprint("");
      await loadHistory();
    } catch (error) {
      toast.error(error instanceof Error ? error.message : "Impossible de charger le contenu SEO.");
    } finally {
      setLoading(false);
    }
  };

  useEffect(() => {
    void load();
  }, []);

  const updatePage = (key: keyof HomeSeoPageFields, value: string) => {
    setEditor((current) => current && ({ ...current, page: { ...current.page, [key]: value } }));
    setPreview(null);
  };

  const updateBlock = (index: number, key: keyof HomeSeoBlockFields, value: string | number | boolean) => {
    setEditor((current) => current && ({
      ...current,
      blocks: current.blocks.map((block, blockIndex) =>
        blockIndex === index ? { ...block, [key]: value } : block
      ),
    }));
    setPreview(null);
  };

  const updateFaq = (index: number, key: keyof HomeSeoFaqFields, value: string | number | boolean) => {
    setEditor((current) => current && ({
      ...current,
      faqs: current.faqs.map((faq, faqIndex) =>
        faqIndex === index ? { ...faq, [key]: value } : faq
      ),
    }));
    setPreview(null);
  };

  const handleSaveDraft = async () => {
    if (!editor) return;
    setSaving(true);
    try {
      const result = await api.put<HomeSeoAdminData>("/admin/seo/home-content/draft", editor);
      setData(result);
      setEditor(result.editor);
      setPreview(null);
      setPreviewFingerprint("");
      toast.success("Brouillon enregistré.");
      await loadHistory(historyFilters, 1);
    } catch (error) {
      toast.error(error instanceof Error ? error.message : "Le brouillon n’a pas pu être enregistré.");
    } finally {
      setSaving(false);
    }
  };

  const handlePreview = async () => {
    if (!editor) return;
    setSaving(true);
    try {
      const result = await api.post<{ preview: Record<string, any> }>("/admin/seo/home-content/preview", editor);
      setPreview(result.preview);
      setPreviewFingerprint(editorFingerprint);
      toast.success("Aperçu généré à partir du contenu courant.");
    } catch (error) {
      setPreview(null);
      toast.error(error instanceof Error ? error.message : "L’aperçu n’a pas pu être généré.");
    } finally {
      setSaving(false);
    }
  };

  const handlePublish = async () => {
    if (!preview || previewFingerprint !== editorFingerprint) {
      toast.error("Générez un nouvel aperçu avant publication.");
      return;
    }
    if (!window.confirm("Publier le brouillon affiché dans l’aperçu ? Il remplacera immédiatement le contenu public.")) return;
    setSaving(true);
    try {
      const result = await api.post<HomeSeoAdminData>("/admin/seo/home-content/publish", {});
      setData(result);
      setEditor(result.editor);
      setPreview(null);
      setPreviewFingerprint("");
      toast.success("Contenu SEO publié.");
      await queryClient.invalidateQueries({ queryKey: HOME_SEO_CONTENT_QUERY_KEY });
      await loadHistory(historyFilters, 1);
    } catch (error) {
      toast.error(error instanceof Error ? error.message : "La publication a échoué.");
    } finally {
      setSaving(false);
    }
  };

  const handleFlagSave = async () => {
    if (flagValue === Boolean(data?.flags?.value)) return;
    const effects = [
      "les mentions de livraison dans les blocs présentation, prix et showrooms",
      "la description meta de l’accueil",
      "la question FAQ sur la livraison",
      "la FAQ visible et son JSON-LD",
    ];
    const confirmation = flagValue
      ? `Confirmez-vous l’affirmation de livraison gratuite ? Cela fera apparaître ${effects.join(", ")}.`
      : `Confirmez-vous la désactivation de l’affirmation ? Cela retirera ${effects.join(", ")}.`;
    if (!window.confirm(confirmation)) {
      setFlagValue(Boolean(data?.flags?.value));
      return;
    }
    setSaving(true);
    try {
      const result = await api.put<HomeSeoAdminData>("/admin/seo/home-content/flags/delivery-claim", {
        value: flagValue,
        confirmed: true,
      });
      setData(result);
      setEditor(result.editor);
      setPreview(null);
      toast.success("Réglage enregistré et historisé.");
      await queryClient.invalidateQueries({ queryKey: HOME_SEO_CONTENT_QUERY_KEY });
      await loadHistory(historyFilters, 1);
    } catch (error) {
      setFlagValue(Boolean(data?.flags?.value));
      toast.error(error instanceof Error ? error.message : "Le réglage n’a pas pu être modifié.");
    } finally {
      setSaving(false);
    }
  };

  const handleRestore = async (revision: HomeSeoRevision) => {
    const confirmation = revision.subject_type === "flag"
      ? "Restaurer l’ancienne valeur de ce réglage ? Elle sera appliquée immédiatement."
      : "Restaurer l’ancienne valeur de cet élément comme brouillon ? Le contenu public ne changera qu’après publication.";
    if (!window.confirm(confirmation)) return;
    setSaving(true);
    try {
      const result = await api.post<HomeSeoAdminData>(
        `/admin/seo/home-content/revisions/${revision.id}/restore`,
        {}
      );
      setData(result);
      setEditor(result.editor);
      setPreview(null);
      setPreviewFingerprint("");
      toast.success("Version restaurée dans le brouillon.");
      await loadHistory(historyFilters, 1);
    } catch (error) {
      toast.error(error instanceof Error ? error.message : "La restauration a échoué.");
    } finally {
      setSaving(false);
    }
  };

  const handleRestoreOperation = async (operation: HomeSeoHistoryOperation) => {
    if (!operation.batch_id) return;
    if (!window.confirm(`Restaurer les ${operation.items.length} éléments de cette opération ? Le contenu éditorial sera remis en brouillon; les réglages seront appliqués immédiatement.`)) return;
    setSaving(true);
    try {
      const result = await api.post<HomeSeoAdminData>(
        `/admin/seo/home-content/revisions/batches/${operation.batch_id}/restore`,
        {}
      );
      setData(result);
      setEditor(result.editor);
      setPreview(null);
      setPreviewFingerprint("");
      toast.success("Opération restaurée.");
      await loadHistory(historyFilters, 1);
    } catch (error) {
      toast.error(error instanceof Error ? error.message : "La restauration de l’opération a échoué.");
    } finally {
      setSaving(false);
    }
  };

  const handleAddFaq = () => {
    setEditor((current) => {
      if (!current) return current;
      const nextPosition = Math.max(0, ...current.faqs.map((faq) => Number(faq.position) || 0)) + 10;
      return {
        ...current,
        faqs: [...current.faqs, {
          position: nextPosition,
          question: "",
          answer: "",
          enabled: true,
          requires_variables: [],
        }],
      };
    });
    setPreview(null);
  };

  if (loading) {
    return withLayout(<div className="flex min-h-64 items-center justify-center"><Loader2 className="h-6 w-6 animate-spin" /></div>);
  }
  if (!editor || !data) {
    return withLayout(<p role="alert">Le contenu SEO n’a pas pu être chargé.</p>);
  }

  return withLayout(
      <div className="mx-auto max-w-5xl space-y-6">
        <header className="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
          <div>
            <p className="text-xs font-bold uppercase tracking-widest text-primary">Référencement</p>
            <h1 className="mt-1 text-2xl font-black md:text-3xl">SEO de la page d’accueil</h1>
            <p className="mt-2 text-sm text-muted-foreground">Les modifications restent en brouillon jusqu’à leur publication.</p>
          </div>
          <span className={`w-fit rounded-full px-3 py-1 text-xs font-bold ${data.has_draft ? "bg-amber-500/10 text-amber-700" : "bg-emerald-500/10 text-emerald-700"}`}>
            {data.has_draft ? "Brouillon en attente" : "Contenu publié"}
          </span>
        </header>

        <section className="space-y-4 rounded-2xl border bg-card p-4 sm:p-6">
          <h2 className="flex items-center gap-2 text-lg font-bold"><Settings2 className="h-5 w-5" /> Métadonnées</h2>
          <Field label="Titre meta — maximum 60 caractères" value={editor.page.meta_title} maxLength={60} onChange={(value) => updatePage("meta_title", value)} />
          <Field label="Description meta — maximum 160 caractères" value={editor.page.meta_description} maxLength={160} multiline onChange={(value) => updatePage("meta_description", value)} />
          <Field label="Titre de la FAQ" value={editor.page.faq_title} maxLength={160} onChange={(value) => updatePage("faq_title", value)} />
        </section>

        <section className="space-y-4">
          <h2 className="text-lg font-bold">Blocs éditoriaux</h2>
          {editor.blocks.map((block, index) => (
            <article key={block.block_key} className="space-y-4 rounded-2xl border bg-card p-4 sm:p-6">
              <div className="flex flex-wrap items-center justify-between gap-3">
                <h3 className="font-bold">{blockLabels[block.block_key] || block.block_key}</h3>
                <label className="flex items-center gap-2 text-sm">
                  <input type="checkbox" checked={block.enabled} onChange={(event) => updateBlock(index, "enabled", event.target.checked)} />
                  Activé
                </label>
              </div>
              <div className="grid gap-4 sm:grid-cols-2">
                <Field label="Titre" value={block.title} maxLength={160} onChange={(value) => updateBlock(index, "title", value)} />
                <Field label="Libellé du lien" value={block.cta_label} maxLength={80} onChange={(value) => updateBlock(index, "cta_label", value)} />
              </div>
              {block.block_key === "medico" && (
                <label className="block space-y-1 text-sm font-semibold">
                  <span>Produit associé au bloc</span>
                  <select
                    className="h-10 w-full rounded-md border border-input bg-background px-3 text-sm font-normal"
                    value={editor.page.medico_product_slug}
                    onChange={(event) => updatePage("medico_product_slug", event.target.value)}
                  >
                    {editor.page.medico_product_slug && !data.products.some((product) => product.slug === editor.page.medico_product_slug) && (
                      <option value={editor.page.medico_product_slug}>Produit indisponible — choisissez un produit</option>
                    )}
                    {data.products.map((product) => (
                      <option key={product.slug} value={product.slug}>
                        {product.name}{product.gamme ? ` — ${product.gamme}` : ""}
                      </option>
                    ))}
                  </select>
                  <span className="block text-xs font-normal text-muted-foreground">
                    Le titre et le texte du bloc restent manuels : adaptez-les au produit avant publication.
                  </span>
                </label>
              )}
              <Field label="Texte — maximum 3 000 caractères; HTML limité aux balises autorisées" value={block.body} maxLength={3000} multiline onChange={(value) => updateBlock(index, "body", value)} />
              {block.block_key === "medico" && (
                <p className="text-xs text-muted-foreground">
                  Variables du produit sélectionné : <code>:produit_name</code> et <code>:produit_warranty_sentence</code>.
                </p>
              )}
              <div className="grid gap-4 sm:grid-cols-2">
                {block.block_key === "medico" ? (
                  <div className="space-y-1">
                    <span className="text-sm font-semibold">URL du produit</span>
                    <p className="rounded-md border bg-muted px-3 py-2 text-sm text-muted-foreground">
                      {selectedMedicoProduct ? `/produit/${selectedMedicoProduct.slug}` : "Sélectionnez un produit"}
                    </p>
                  </div>
                ) : (
                  <Field label="Lien interne existant" value={block.cta_url} maxLength={255} onChange={(value) => updateBlock(index, "cta_url", value)} />
                )}
                <Field label="Position" value={String(block.position)} onChange={(value) => updateBlock(index, "position", Number(value) || 0)} />
              </div>
            </article>
          ))}
        </section>

        <section className="space-y-4 rounded-2xl border bg-card p-4 sm:p-6">
          <div className="flex flex-wrap items-center justify-between gap-3">
            <h2 className="text-lg font-bold">FAQ</h2>
            <Button type="button" variant="outline" onClick={handleAddFaq}><Plus className="mr-2 h-4 w-4" /> Ajouter une question</Button>
          </div>
          {editor.faqs.map((faq, index) => (
            <article key={faq.id ?? `new-${index}`} className="space-y-3 rounded-xl border p-4">
              <div className="flex flex-wrap items-center justify-between gap-3">
                <span className="text-sm font-bold">Question {index + 1}</span>
                <div className="flex items-center gap-4">
                  <label className="flex items-center gap-2 text-sm">
                    <input type="checkbox" checked={faq.enabled} onChange={(event) => updateFaq(index, "enabled", event.target.checked)} />
                    Visible
                  </label>
                  <label className="flex items-center gap-2 text-sm">
                    Position
                    <Input className="h-9 w-20" type="number" min={1} value={faq.position} onChange={(event) => updateFaq(index, "position", Number(event.target.value) || 0)} />
                  </label>
                </div>
              </div>
              <Field label="Question — maximum 250 caractères" value={faq.question} maxLength={250} onChange={(value) => updateFaq(index, "question", value)} />
              <Field label="Réponse — maximum 2 000 caractères" value={faq.answer} maxLength={2000} multiline onChange={(value) => updateFaq(index, "answer", value)} />
            </article>
          ))}
        </section>

        <section className="space-y-3 rounded-2xl border bg-card p-4 sm:p-6">
          <h2 className="text-lg font-bold">Réglage de livraison</h2>
          <p className="text-sm text-muted-foreground">La confirmation change les mentions de livraison dans le HTML public, la meta description, la FAQ et le JSON-LD.</p>
          <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
            <label className="flex items-center gap-3 text-sm font-semibold">
              <input type="checkbox" checked={flagValue} onChange={(event) => setFlagValue(event.target.checked)} />
              Livraison gratuite confirmée
            </label>
            <Button type="button" variant="outline" disabled={saving || flagValue === Boolean(data.flags?.value)} onClick={handleFlagSave}>
              Confirmer le réglage
            </Button>
          </div>
        </section>

        <section className="space-y-4 rounded-2xl border bg-card p-4 sm:p-6">
          <div className="flex flex-wrap gap-2">
            <Button type="button" variant="outline" disabled={saving} onClick={handleSaveDraft}>
              <Save className="mr-2 h-4 w-4" /> Enregistrer le brouillon
            </Button>
            <Button type="button" variant="outline" disabled={saving} onClick={handlePreview}>
              <Eye className="mr-2 h-4 w-4" /> Aperçu
            </Button>
            <Button type="button" disabled={saving || !data.has_draft || !preview || previewFingerprint !== editorFingerprint} onClick={handlePublish}>
              {saving ? <Loader2 className="mr-2 h-4 w-4 animate-spin" /> : <Send className="mr-2 h-4 w-4" />}
              Publier l’aperçu
            </Button>
          </div>
          {preview && (
            <div className="space-y-4 rounded-xl border-2 border-primary/30 bg-muted/30 p-4" aria-label="Aperçu non publié">
              <div className="flex items-center gap-2 font-bold"><Check className="h-4 w-4 text-emerald-600" /> Aperçu non publié — vérifiez avant de publier</div>
              <p className="text-sm font-bold">{preview.meta?.title}</p>
              <p className="text-sm text-muted-foreground">{preview.meta?.description}</p>
              {Object.entries(preview.blocks || {}).map(([key, block]: [string, any]) => (
                <div key={key} className="rounded-lg bg-background p-3">
                  <h3 className="font-bold">{block?.title || block}</h3>
                  {typeof block?.body === "string" && <p className="mt-2 whitespace-pre-wrap text-sm">{block.body.replace(/<\/?[^>]+>/g, "")}</p>}
                  {block?.cta_label && <p className="mt-2 text-xs text-primary">{block.cta_label} → {block.cta_url}</p>}
                </div>
              ))}
              <div className="space-y-2">
                <h3 className="font-bold">{preview.blocks?.faq_title}</h3>
                {(preview.faq || []).map((faq: { question: string; answer: string }) => (
                  <details key={faq.question} className="rounded-lg border bg-background p-3">
                    <summary className="cursor-pointer font-semibold">{faq.question}</summary>
                    <p className="mt-2 whitespace-pre-wrap text-sm">{faq.answer.replace(/<\/?[^>]+>/g, "")}</p>
                  </details>
                ))}
              </div>
            </div>
          )}
        </section>

        <section className="space-y-4 rounded-2xl border bg-card p-4 sm:p-6">
          <h2 className="flex items-center gap-2 text-lg font-bold"><History className="h-5 w-5" /> Historique</h2>
          <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-5">
            <label className="space-y-1 text-xs font-semibold">
              <span>Action</span>
              <select
                className="h-10 w-full rounded-md border border-input bg-background px-3 text-sm"
                value={historyFilters.action}
                onChange={(event) => setHistoryFilters((current) => ({ ...current, action: event.target.value }))}
              >
                <option value="">Toutes</option>
                <option value="draft_saved">Brouillon enregistré</option>
                <option value="published">Publication</option>
                <option value="restored">Restauration</option>
                <option value="flag_updated">Réglage modifié</option>
              </select>
            </label>
            <label className="space-y-1 text-xs font-semibold">
              <span>Type</span>
              <select
                className="h-10 w-full rounded-md border border-input bg-background px-3 text-sm"
                value={historyFilters.type}
                onChange={(event) => setHistoryFilters((current) => ({ ...current, type: event.target.value }))}
              >
                <option value="">Tous</option>
                <option value="page">Page</option>
                <option value="block">Bloc</option>
                <option value="faq">FAQ</option>
                <option value="flag">Réglage</option>
              </select>
            </label>
            <label className="space-y-1 text-xs font-semibold">
              <span>Du</span>
              <Input type="date" value={historyFilters.date_from} onChange={(event) => setHistoryFilters((current) => ({ ...current, date_from: event.target.value }))} />
            </label>
            <label className="space-y-1 text-xs font-semibold">
              <span>Au</span>
              <Input type="date" value={historyFilters.date_to} onChange={(event) => setHistoryFilters((current) => ({ ...current, date_to: event.target.value }))} />
            </label>
            <div className="flex items-end">
              <Button type="button" variant="outline" disabled={historyLoading} onClick={() => void loadHistory(historyFilters, 1)}>
                {historyLoading ? <Loader2 className="mr-2 h-4 w-4 animate-spin" /> : <History className="mr-2 h-4 w-4" />}
                Filtrer
              </Button>
            </div>
          </div>

          {!history || history.operations.length === 0 ? (
            <p className="text-sm text-muted-foreground">
              {historyLoading ? "Chargement de l’historique…" : "Aucune opération pour ces filtres."}
            </p>
          ) : (
            <div className="space-y-3">
              {history.operations.map((operation) => {
                const action = operation.action || "";
                const restorableItems = operation.items.filter((item) => item.old_value !== null).length;
                return (
                  <details key={operation.id} className={`rounded-xl border p-3 ${action === "published" ? "border-emerald-500/50 bg-emerald-500/[0.03]" : "bg-card"}`}>
                    <summary className="cursor-pointer list-none">
                      <div className="flex flex-col justify-between gap-3 sm:flex-row sm:items-center">
                        <div className="space-y-1">
                          <span className={`inline-flex rounded-full border px-2.5 py-1 text-xs font-bold ${actionStyles[action] || "border-border bg-muted text-foreground"}`}>
                            {actionLabels[action] || action || "Opération"}
                          </span>
                          <p className="text-xs text-muted-foreground">
                            {operation.user?.name || "Utilisateur supprimé"} · {new Date(operation.created_at).toLocaleString()} · {operation.items.length} élément(s)
                          </p>
                        </div>
                      </div>
                    </summary>
                    <div className="mt-4 space-y-3 border-t pt-3">
                      {operation.batch_id && restorableItems > 0 && (
                        <div className="flex justify-end">
                          <Button type="button" size="sm" variant="outline" disabled={saving} onClick={() => void handleRestoreOperation(operation)}>
                            <RotateCcw className="mr-2 h-4 w-4" /> Restaurer toute l’opération
                          </Button>
                        </div>
                      )}
                      {operation.items.map((revision) => (
                        <article key={revision.id} className="space-y-3 rounded-lg border bg-background p-3">
                          <div className="flex flex-col justify-between gap-2 sm:flex-row sm:items-center">
                            <div>
                              <p className="text-sm font-bold">{revision.label}</p>
                              <p className="text-xs text-muted-foreground">
                                {actionLabels[revision.action] || revision.action} · {revision.user?.name || "Utilisateur supprimé"}
                              </p>
                            </div>
                            {revision.old_value !== null && (
                              <Button type="button" size="sm" variant="outline" disabled={saving} onClick={() => void handleRestore(revision)}>
                                <RotateCcw className="mr-2 h-4 w-4" /> Restaurer cet élément
                              </Button>
                            )}
                          </div>
                          <RevisionComparison revision={revision} />
                        </article>
                      ))}
                    </div>
                  </details>
                );
              })}
              <div className="flex flex-col justify-between gap-2 border-t pt-3 text-sm sm:flex-row sm:items-center">
                <span className="text-muted-foreground">
                  {history.pagination.total} opération(s) · page {history.pagination.current_page} sur {history.pagination.last_page}
                </span>
                <div className="flex gap-2">
                  <Button
                    type="button"
                    size="sm"
                    variant="outline"
                    disabled={historyLoading || history.pagination.current_page <= 1}
                    onClick={() => void loadHistory(historyFilters, history.pagination.current_page - 1)}
                  >
                    Précédent
                  </Button>
                  <Button
                    type="button"
                    size="sm"
                    variant="outline"
                    disabled={historyLoading || history.pagination.current_page >= history.pagination.last_page}
                    onClick={() => void loadHistory(historyFilters, history.pagination.current_page + 1)}
                  >
                    Suivant
                  </Button>
                </div>
              </div>
            </div>
          )}
        </section>
      </div>
  );
}

function RevisionComparison({ revision }: { revision: HomeSeoRevision }) {
  const oldValue = revision.old_value ?? {};
  const newValue = revision.new_value ?? {};
  const fields = [...new Set([...Object.keys(oldValue), ...Object.keys(newValue)])]
    .filter((field) => !["block_key", "faq_key"].includes(field))
    .filter((field) => JSON.stringify(oldValue[field]) !== JSON.stringify(newValue[field]));

  if (fields.length === 0) {
    return <p className="text-xs text-muted-foreground">Aucune comparaison de champ disponible.</p>;
  }

  return (
    <div className="overflow-hidden rounded-lg border text-xs">
      <div className="grid grid-cols-2 bg-muted font-bold md:grid-cols-[minmax(8rem,0.7fr)_1fr_1fr]">
        <span className="col-span-2 p-2 md:col-span-1">Champ</span>
        <span className="p-2">Ancien</span>
        <span className="p-2">Nouveau</span>
      </div>
      {fields.map((field) => (
        <div key={field} className="grid grid-cols-2 border-t md:grid-cols-[minmax(8rem,0.7fr)_1fr_1fr]">
          <strong className="col-span-2 p-2 md:col-span-1">{fieldLabels[field] || field}</strong>
          <div className="border-t p-2 whitespace-pre-wrap break-words md:border-l md:border-t-0">
            {formatRevisionValue(oldValue[field], "old")}
          </div>
          <div className="border-t p-2 whitespace-pre-wrap break-words md:border-l md:border-t-0">
            {formatRevisionValue(newValue[field], "new")}
          </div>
        </div>
      ))}
    </div>
  );
}

function formatRevisionValue(value: unknown, side: "old" | "new"): string {
  if (value === undefined || value === null || value === "" || (Array.isArray(value) && value.length === 0)) {
    return side === "old" ? "Aucune valeur précédente" : "Valeur vide";
  }
  if (typeof value === "boolean") return value ? "Oui" : "Non";
  return typeof value === "object" ? JSON.stringify(value, null, 2) : String(value);
}

function Field({
  label,
  value,
  maxLength,
  multiline = false,
  onChange,
}: {
  label: string;
  value: string;
  maxLength?: number;
  multiline?: boolean;
  onChange: (value: string) => void;
}) {
  const className = "w-full rounded-md border border-input bg-background px-3 py-2 text-sm";
  return (
    <label className="block space-y-1.5 text-sm font-medium">
      <span className="flex flex-wrap justify-between gap-2">
        <span>{label}</span>
        {maxLength && <span className="text-xs text-muted-foreground">{value.length}/{maxLength}</span>}
      </span>
      {multiline ? (
        <textarea className={`${className} min-h-24 resize-y`} maxLength={maxLength} value={value} onChange={(event) => onChange(event.target.value)} />
      ) : (
        <Input maxLength={maxLength} value={value} onChange={(event) => onChange(event.target.value)} />
      )}
    </label>
  );
}
