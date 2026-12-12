type ToastOptions = {
  description?: string;
};

export function showToast(
  type: "success" | "error",
  title: string,
  options?: ToastOptions
): void {
  void import("sonner")
    .then(({ toast }) => {
      if (type === "success") toast.success(title, options);
      else toast.error(title, options);
    })
    .catch((error: unknown) => {
      console.error("Unable to load toast notifications.", error);
    });
}
