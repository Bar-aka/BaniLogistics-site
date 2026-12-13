(function () {
  if (window.matchMedia && window.matchMedia("(prefers-reduced-motion: reduce)").matches) {
    return;
  }

  if (document.querySelector(".holiday-snow")) return;

  const snow = document.createElement("div");
  snow.className = "holiday-snow";
  snow.setAttribute("aria-hidden", "true");

  for (let index = 0; index < 42; index += 1) {
    const flake = document.createElement("i");
    flake.className = "holiday-flake";
    flake.style.setProperty("--flake-x", Math.random() * 100 + "vw");
    flake.style.setProperty("--flake-size", 3 + Math.random() * 5 + "px");
    flake.style.setProperty("--flake-opacity", 0.35 + Math.random() * 0.6);
    flake.style.setProperty("--flake-duration", 7 + Math.random() * 11 + "s");
    flake.style.setProperty("--flake-delay", -Math.random() * 18 + "s");
    snow.appendChild(flake);
  }

  document.body.appendChild(snow);
}());

