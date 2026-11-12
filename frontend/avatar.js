import './theme.js';

// Sidebar profile picture (card #280): show the user's picture in the small circle by the username.
// With no picture (404), not logged in (401) or any failure, the initials stay as they are.
// Resolved from this file's URL, so the path is right from root pages and from frontend/ pages.
const API = new URL('../api/profile_picture.php', import.meta.url).href;
let blobUrl = null;

function showPicture(blob) {
  const circles = document.querySelectorAll('.who .av');
  if (!circles.length) return;
  const oldUrl = blobUrl;
  blobUrl = URL.createObjectURL(blob);
  circles.forEach(circle => {
    let img = circle.querySelector('img');
    if (!img) {
      img = document.createElement('img');
      img.alt = 'Your profile picture';
      img.style.cssText = 'display:block;width:100%;height:100%;border-radius:50%;object-fit:cover';
      circle.replaceChildren(img);
    }
    img.src = blobUrl;
  });
  if (oldUrl) URL.revokeObjectURL(oldUrl);
}

async function loadPicture(bust) {
  try {
    const res = await fetch(bust ? API + '?t=' + Date.now() : API, { credentials: 'same-origin', cache: 'no-store' });
    if (res.status !== 200) return;
    const blob = await res.blob();
    if (blob.type.startsWith('image/')) showPicture(blob);
  } catch { /* keep the initials */ }
}

// The Profile page fires this after a successful upload or change.
document.addEventListener('profile-picture-changed', () => loadPicture(true));

loadPicture(false);
