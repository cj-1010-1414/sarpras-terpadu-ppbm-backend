const saved = localStorage.getItem("ppbm-theme");
const theme =
  saved ||
  (window.matchMedia("(prefers-color-scheme: dark)").matches
    ? "ppbm-dark"
    : "ppbm-light");
document.documentElement.setAttribute("data-theme", theme);
