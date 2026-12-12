import { useEffect, useRef, useState } from "react";
import { useParams, useNavigate } from "react-router-dom";
import { Loader2, Play, ChevronLeft, Calendar, Tag, Share2 } from "lucide-react";
import ResponsiveImage from "@/components/ResponsiveImage";
import { getBlogVideoStreamUrl, useBlogPost } from "@/hooks/useBlog";
import { getImageUrl } from "@/utils/imageUtils";

function BlogPostVideo({ slug, title, imageUrl }: {
  slug: string;
  title: string;
  imageUrl?: string;
}) {
  const videoRef = useRef<HTMLVideoElement>(null);
  const [streamUrl, setStreamUrl] = useState<string | null>(null);
  const [isLoading, setIsLoading] = useState(false);
  const [loadError, setLoadError] = useState(false);
  const [autoPlayBlocked, setAutoPlayBlocked] = useState(false);

  useEffect(() => {
    if (!streamUrl || !videoRef.current) return;
    void videoRef.current.play().catch(() => setAutoPlayBlocked(true));
  }, [streamUrl]);

  const loadVideo = async () => {
    setIsLoading(true);
    setLoadError(false);
    setAutoPlayBlocked(false);
    try {
      setStreamUrl(await getBlogVideoStreamUrl(slug));
    } catch {
      setLoadError(true);
    } finally {
      setIsLoading(false);
    }
  };

  return (
    <div className="relative mb-8 overflow-hidden rounded-3xl bg-black">
      {streamUrl ? (
        <video
          ref={videoRef}
          src={streamUrl}
          poster={imageUrl ? getImageUrl(imageUrl) : undefined}
          controls
          controlsList="nodownload"
          disablePictureInPicture
          playsInline
          preload="none"
          onContextMenu={(event) => event.preventDefault()}
          onError={() => setLoadError(true)}
          className="w-full max-h-[70vh] object-contain"
          aria-label={`Vidéo de l’article ${title}`}
        />
      ) : (
        <>
          {imageUrl ? (
            <ResponsiveImage
              imagePath={imageUrl}
              width={1200}
              widths={[384, 768, 1200]}
              sizes="(min-width: 1024px) 896px, 100vw"
              alt=""
              className="w-full max-h-[70vh] object-contain"
            />
          ) : (
            <div className="flex aspect-video items-center justify-center">
              <Play className="h-10 w-10 text-white/70" aria-hidden="true" />
            </div>
          )}
          <button
            type="button"
            onClick={loadVideo}
            disabled={isLoading}
            aria-label={`Lire la vidéo de l’article « ${title} »`}
            className="absolute inset-0 flex items-center justify-center bg-black/10 transition-colors hover:bg-black/25 disabled:cursor-wait"
          >
            <span className="flex h-16 w-16 items-center justify-center rounded-full bg-white/95 text-primary shadow-lg">
              {isLoading
                ? <Loader2 className="h-7 w-7 animate-spin" aria-hidden="true" />
                : <Play className="ml-1 h-7 w-7 fill-current" aria-hidden="true" />}
            </span>
          </button>
        </>
      )}
      {loadError && (
        <span role="status" className="absolute bottom-2 left-2 right-2 rounded bg-black/75 px-2 py-1 text-center text-xs text-white">
          {streamUrl
            ? "Impossible de charger la vidéo. Réessayez dans quelques instants."
            : "Impossible d’obtenir l’accès à la vidéo. Réessayez dans quelques instants."}
        </span>
      )}
      {autoPlayBlocked && !loadError && (
        <span role="status" className="absolute bottom-2 left-2 right-2 rounded bg-black/75 px-2 py-1 text-center text-xs text-white">
          Appuyez sur Lecture dans le lecteur pour démarrer la vidéo.
        </span>
      )}
    </div>
  );
}

export default function BlogPost() {
  const { slug } = useParams<{ slug: string }>();
  const navigate = useNavigate();
  const { data: post, isLoading } = useBlogPost(slug);

  const shareUrl = typeof window !== "undefined" ? window.location.href : "";
  const shareText = post ? `${post.title} - Super Siesta` : "";

  const shareLinks = [
    { name: "Facebook", url: `https://www.facebook.com/sharer/sharer.php?u=${encodeURIComponent(shareUrl)}`, icon: "📘" },
    { name: "Twitter", url: `https://twitter.com/intent/tweet?text=${encodeURIComponent(shareText)}&url=${encodeURIComponent(shareUrl)}`, icon: "🐦" },
    { name: "WhatsApp", url: `https://wa.me/?text=${encodeURIComponent(shareText + " " + shareUrl)}`, icon: "💬" },
    { name: "LinkedIn", url: `https://www.linkedin.com/sharing/share-offsite/?url=${encodeURIComponent(shareUrl)}`, icon: "💼" },
  ];

  if (isLoading) return <main className="min-h-screen flex items-center justify-center"><Loader2 className="w-8 h-8 animate-spin text-primary" /></main>;

  if (!post) {
    return (
      <main className="min-h-screen flex items-center justify-center">
        <div className="text-center">
          <p className="text-muted-foreground mb-4">Article non trouvé.</p>
          <button onClick={() => navigate("/blog")} className="text-primary hover:underline">← Retour au blog</button>
        </div>
      </main>
    );
  }

  return (
    <main className="max-w-4xl mx-auto min-h-screen px-4 py-10">
      <button onClick={() => navigate("/blog")} className="flex items-center gap-1 text-sm text-muted-foreground hover:text-primary mb-6 transition-colors">
        <ChevronLeft className="w-4 h-4" /> Retour au blog
      </button>

      <article>
        {post.image_url && !post.has_video && !post.video_url && (
          <div className="aspect-square rounded-3xl overflow-hidden mb-8 bg-muted">
            <ResponsiveImage
              imagePath={post.image_url}
              width={1200}
              widths={[384, 768, 1200]}
              sizes="(min-width: 1024px) 896px, 100vw"
              alt={post.title}
              className="w-full h-full object-cover"
              intrinsicWidth={1200}
              intrinsicHeight={1200}
              loading="eager"
              fetchPriority="high"
            />
          </div>
        )}

        {(post.has_video || post.video_url) && (
          <BlogPostVideo
            slug={post.slug}
            title={post.title}
            imageUrl={post.image_url}
          />
        )}

        <div className="flex items-center gap-3 mb-4">
          <span className={`text-xs font-bold px-2.5 py-1 rounded-full ${post.category === "conseil" ? "bg-accent text-accent-foreground" : "bg-secondary/10 text-secondary"}`}>
            {post.category === "conseil" ? "Conseil" : "Actualité"}
          </span>
          {post.published_at && (
            <span className="text-sm text-muted-foreground flex items-center gap-1">
              <Calendar className="w-4 h-4" />
              {new Date(post.published_at).toLocaleDateString("fr-FR", { day: "numeric", month: "long", year: "numeric" })}
            </span>
          )}
        </div>

        <h1 className="text-3xl md:text-4xl font-black mb-6">{post.title}</h1>

        {/* Content - simple markdown-like rendering */}
        <div className="prose prose-lg max-w-none text-foreground">
          {(post.content || "").split("\n").map((line, i) => {
            if (line.startsWith("### ")) return <h3 key={i} className="text-xl font-bold mt-6 mb-3">{line.slice(4)}</h3>;
            if (line.startsWith("## ")) return <h2 key={i} className="text-2xl font-black mt-8 mb-4">{line.slice(3)}</h2>;
            if (line.startsWith("- ")) return <li key={i} className="text-muted-foreground ml-4 mb-1">{line.slice(2)}</li>;
            if (line.trim() === "") return <br key={i} />;
            return <p key={i} className="text-muted-foreground leading-relaxed mb-3">{line}</p>;
          })}
        </div>

        {/* Tags */}
        {post.tags && post.tags.length > 0 && (
          <div className="flex flex-wrap gap-2 mt-8 pt-6 border-t border-border">
            <Tag className="w-4 h-4 text-muted-foreground" />
            {post.tags.map((t) => (
              <span key={t} className="text-xs bg-muted px-3 py-1 rounded-full">{t}</span>
            ))}
          </div>
        )}

        {/* Share */}
        <div className="mt-8 pt-6 border-t border-border">
          <p className="text-sm font-bold mb-3 flex items-center gap-2"><Share2 className="w-4 h-4" /> Partager cet article</p>
          <div className="flex gap-2">
            {shareLinks.map((s) => (
              <a key={s.name} href={s.url} target="_blank" rel="noopener noreferrer" aria-label={`Partager sur ${s.name} (s'ouvre dans un nouvel onglet)`} className="bg-muted hover:bg-accent px-4 py-2 rounded-xl text-sm font-medium transition-colors flex items-center gap-2">
                <span>{s.icon}</span> {s.name}
              </a>
            ))}
          </div>
        </div>
      </article>
    </main>
  );
}
