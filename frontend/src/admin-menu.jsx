import React from 'react';

const sections = [
  ['sklep', 'Sklep'], ['konta', 'Konta'], ['statystyki', 'Statystyki'],
  ['wykresy', 'Wykresy'], ['stany-magazynowe', 'Stany'],
  ['uzytkownicy', 'Użytkownicy'], ['zarzadzanie', 'Zarządzanie'],
];

export default function AdminMenu({ Link, moderation = false }) {
  const scrollTo = id => {
    sessionStorage.setItem('admin-section', id);
    setTimeout(() => {
      const target = document.getElementById(id);
      if (target) { target.scrollIntoView({ behavior: 'smooth', block: 'start' }); sessionStorage.removeItem('admin-section'); }
    }, 100);
  };
  return <aside className="admin-sidebar">
    <h2>Menu</h2>
    <nav className="admin-menu" aria-label="Menu administratora">
      {sections.map(([id, label]) => <Link key={id} to="/admin" onClick={() => scrollTo(id)}>{label}</Link>)}
      <Link to="/moderacja" aria-current={moderation ? 'page' : undefined}>Moderacja komentarzy</Link>
      {moderation && <div className="admin-menu-sub">
        <Link to="/moderacja?view=kary" aria-current={new URLSearchParams(location.search).get('view') === 'kary' ? 'page' : undefined}>Kwoty kar</Link>
        <Link to="/moderacja?status=pending" aria-current={!new URLSearchParams(location.search).get('view') && (new URLSearchParams(location.search).get('status') || 'pending') === 'pending' ? 'page' : undefined}>Komentarze oczekujące</Link>
        <Link to="/moderacja?status=rejected" aria-current={new URLSearchParams(location.search).get('status') === 'rejected' ? 'page' : undefined}>Komentarze usunięte</Link>
        <Link to="/moderacja?status=approved" aria-current={new URLSearchParams(location.search).get('status') === 'approved' ? 'page' : undefined}>Komentarze opublikowane</Link>
      </div>}
      <hr />
      <Link to="/admin?action=add-product" className="admin-add" onClick={() => scrollTo('product-form')}><span aria-hidden="true">＋</span> Dodaj produkt</Link>
    </nav>
  </aside>;
}
