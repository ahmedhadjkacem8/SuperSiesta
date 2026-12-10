import { createRoot } from "react-dom/client";
import App from "./App.tsx";
import "./index.css";
import { loadThirdParties } from "@/services/thirdParties";

loadThirdParties();
createRoot(document.getElementById("root")!).render(<App />);

requestAnimationFrame(() => {
  requestAnimationFrame(() => {
    const overlay = document.getElementById("boot-overlay");
    if (!overlay) return;
    overlay.style.opacity = "0";
    overlay.style.pointerEvents = "none";
    window.setTimeout(() => overlay.remove(), 200);
  });
});
