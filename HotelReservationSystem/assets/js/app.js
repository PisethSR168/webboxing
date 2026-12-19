/**
 * HOTELPRO - SIDEBAR MANAGEMENT MODULE
 */

// Toggle sidebar open/close state
function toggleSidebar() {
    const sidebar = document.getElementById("sidebar");
    const overlay = document.getElementById("sidebarOverlay");

    sidebar?.classList.toggle("show");
    overlay?.classList.toggle("show");
}

// Explicitly close the sidebar
function closeSidebar() {
    const sidebar = document.getElementById("sidebar");
    const overlay = document.getElementById("sidebarOverlay");

    sidebar?.classList.remove("show");
    overlay?.classList.remove("show");
}

// Event Listeners Initialization
document.addEventListener("DOMContentLoaded", () => {

    // Close mobile sidebar when clicking a navigation link
    document.querySelectorAll(".nav-item").forEach((item) => {
        item.addEventListener("click", () => {
            if (window.innerWidth <= 900) {
                closeSidebar();
            }
        });
    });

    // Close sidebar on ESC key press
    document.addEventListener("keydown", (event) => {
        if (event.key === "Escape") {
            closeSidebar();
        }
    });

});