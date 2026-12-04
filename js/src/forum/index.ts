import app from 'flarum/forum/app';
import extractText from 'flarum/common/utils/extractText';
import { extend } from 'flarum/common/extend';
import LinkButton from 'flarum/common/components/LinkButton';
import HeaderSecondary from 'flarum/forum/components/HeaderSecondary';
import IndexSidebar from 'flarum/forum/components/IndexSidebar';
import LogInButtons from 'flarum/forum/components/LogInButtons';
import LogInButton from 'flarum/forum/components/LogInButton';
import CommentPost from 'flarum/forum/components/CommentPost';
import DiscussionListItem from 'flarum/forum/components/DiscussionListItem';
import TextEditor from 'flarum/common/components/TextEditor';
import Button from 'flarum/common/components/Button';
import ArmoryListAvatar from './components/ArmoryListAvatar';
import ArmoryPostPane from './components/ArmoryPostPane';
import RecruitingWidget from './components/RecruitingWidget';
import TokenWidget from './components/TokenWidget';
import SetPasswordModal from './components/SetPasswordModal';
import { processWowItems } from './wowItems';

app.initializers.add('ernestdefoe-armory', () => {
  // Code-split: each page is its own chunk, fetched the first time someone
  // opens it, so the character sheet never rides along on every other page.
  app.routes['armory'] = { path: '/armory', component: () => import('./components/ArmoryPage') };
  app.routes['armory.guildpage'] = { path: '/guild', component: () => import('./components/GuildPage') };
  app.routes['armory.guildpage.member'] = { path: '/guild/:realm/:name', component: () => import('./components/GuildPage') };
  app.routes['armory.crafting.page'] = { path: '/crafting', component: () => import('./components/CraftingPage') };

  // Blizzard's render CDN occasionally 500s on freshly released item/character
  // media (cross-origin failures also surface as a "CORS" console error). Swap
  // any failed WoW image to a transparent pixel so the bordered gear slot /
  // avatar frame stays put instead of a broken-image glyph. One capturing
  // listener covers every armory image (gear grid, tooltips, item links,
  // avatars) without touching each render path — load errors don't bubble, so
  // capture must be true.
  const BLANK = 'data:image/gif;base64,R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7';
  window.addEventListener(
    'error',
    (e: Event) => {
      const t = e.target as HTMLImageElement | null;
      if (!t || t.tagName !== 'IMG' || !t.src) return;
      if (!/worldofwarcraft\.com/i.test(t.src) || t.dataset.armoryBroken) return;
      t.dataset.armoryBroken = '1';
      t.src = BLANK;
    },
    true
  );

  const trans = (k: string) => app.translator.trans('ernestdefoe-armory.forum.' + k);

  // Bespoke integration: "Now Recruiting" widget (class cards with official
  // Blizzard icons). Queue-based registration — Bespoke drains it whenever it
  // renders, so load order never matters and this is inert without Bespoke.
  // Labels are full locale keys resolved from OUR locale by Bespoke's inspector.
  ((window as any).BespokeWidgetQueue = (window as any).BespokeWidgetQueue || []).push({
    type: 'armory-recruiting',
    label: 'ernestdefoe-armory.forum.recruiting.widget_name',
    icon: '⚔️',
    zones: ['above-list', 'sidebar', 'below-list', 'footer'],
    schema: [
      {
        key: 'title',
        type: 'text',
        label: 'ernestdefoe-armory.forum.recruiting.title_label',
        get default() {
          return extractText(trans('recruiting.widget_name'));
        },
      },
      { key: 'notes', type: 'toggle', label: 'ernestdefoe-armory.forum.recruiting.notes_label', default: true },
      { key: 'applyUrl', type: 'text', label: 'ernestdefoe-armory.forum.recruiting.apply_label', default: '' },
    ],
    component: RecruitingWidget,
  });

  // WoW Token price widget (same queue pattern — inert without Bespoke).
  ((window as any).BespokeWidgetQueue = (window as any).BespokeWidgetQueue || []).push({
    type: 'armory-token',
    label: 'ernestdefoe-armory.forum.token.widget_name',
    icon: '🪙',
    zones: ['sidebar', 'above-list', 'below-list', 'footer'],
    schema: [
      {
        key: 'title',
        type: 'text',
        label: 'ernestdefoe-armory.forum.token.title_label',
        get default() {
          return extractText(trans('token.widget_name'));
        },
      },
    ],
    component: TokenWidget,
  });

  // Links in the main forum navigation (the index sidebar), where nav links live.
  // In Flarum 2 the sidebar nav is IndexSidebar (NOT IndexPage.navItems).
  extend(IndexSidebar.prototype, 'navItems', (items: any) => {
    items.add('armory', LinkButton.component({ icon: 'fab fa-battle-net', href: app.route('armory') }, trans('nav')), -10);

    // The guild roster is public data — show the link to everyone.
    items.add('guild', LinkButton.component({ icon: 'fas fa-shield-halved', href: app.route('armory.guildpage') }, trans('guild_nav')), -10.5);

    items.add('crafting', LinkButton.component({ icon: 'fas fa-hammer', href: app.route('armory.crafting.page') }, trans('crafting_nav')), -10.6);

    // An Arena link too, when the Arena extension (forumaker/arena) is installed.
    // Arena's page is per-user (their deck builder), so only for signed-in members.
    const user = app.session.user;
    if (user && app.routes['user.arena']) {
      items.add(
        'arena',
        LinkButton.component({ icon: 'fas fa-dungeon', href: app.route('user.arena', { username: user.username() }) }, trans('arena')),
        -11
      );
    }
  });

  // "Sign in with Battle.net" social-login button on the log-in / sign-up modals.
  // Only shown once an admin has configured the Battle.net API client.
  extend(LogInButtons.prototype, 'items', (items: any) => {
    if (!app.forum.attribute('armory.configured')) return;
    items.add(
      'battlenet',
      LogInButton.component(
        { className: 'Button LogInButton--battlenet', icon: 'fab fa-battle-net', path: '/auth/battlenet/login' },
        trans('log_in_with_battlenet')
      )
    );
  });

  // Battle.net-only mode: hide the regular Sign Up affordances. The server
  // enforces this too (RequireBattlenetSignUp) — this is just the UI half.
  extend(HeaderSecondary.prototype, 'items', (items: any) => {
    if (app.forum.attribute('armory.bnetOnly') && app.forum.attribute('armory.configured') && items.has('signUp')) {
      items.remove('signUp');
    }
  });

  // Root-level marker so CSS can hide the log-in modal's "Sign Up" footer
  // link, plus the one-time "choose your primary character" onboarding nudge.
  // Attribute reads live in mount — app.forum is not populated during init.
  // 🚨 Extended on the app INSTANCE: Flarum 2 does not register
  // 'flarum/forum/ForumApplication' in its module registry, so importing it
  // gave undefined, `.prototype` threw, and the whole initializer died —
  // every Armory feature after this line silently never ran.
  extend(app, 'mount', function () {
    if (app.forum.attribute('armory.bnetOnly') && app.forum.attribute('armory.configured')) {
      document.documentElement.classList.add('armory-bnet-only');
    }

    // Battle.net sign-ups choose a password before anything else, so turning
    // Battle.net sign-in off later never locks them out.
    if (app.session.user && app.forum.attribute('armoryNeedsPassword')) {
      app.modal.show(SetPasswordModal);
    } else if (app.session.user && app.forum.attribute('armoryNeedsMain')) {
      app.alerts.show(
        {
          type: 'success',
          dismissible: true,
          controls: [LinkButton.component({ href: app.route('armory'), icon: 'fas fa-star' }, trans('needs_main_cta'))],
        },
        trans('needs_main_alert')
      );
    }
  });

  // The author's character pane in each post's side column. It REPLACES the
  // avatar there (the render is the identity); group badges move up beside
  // the username via the Post--armory-pane class + CSS. Data rides in on the
  // serialized user (`armoryMain`) — zero extra requests.
  const paneMain = (post: any) => {
    const user = post?.user?.();
    const main = user && typeof user.attribute === 'function' ? user.attribute('armoryMain') : null;
    return main && main.name ? main : null;
  };

  extend(CommentPost.prototype, 'sideItems', function (this: any, items: any) {
    const main = paneMain(this.attrs.post);
    if (main) {
      items.add('armory', ArmoryPostPane.component({ main }), 90);
      if (items.has('avatar')) items.remove('avatar');
    }
  });

  extend(CommentPost.prototype, 'classes', function (this: any, classes: string[]) {
    if (paneMain(this.attrs.post)) classes.push('Post--armory-pane');
  });

  // Discussion list: the author avatar becomes the main character's bust in a
  // class-colored frame (same tooltip + profile link as the core item). Users
  // without a linked character keep the regular avatar.
  extend(DiscussionListItem.prototype, 'authorItems', function (this: any, items: any) {
    const user = this.attrs.author || this.attrs.discussion?.user?.();
    const main = user && typeof user.attribute === 'function' ? user.attribute('armoryMain') : null;
    if (!user || !main || !(main.avatarUrl || main.renderUrl) || !items.has('avatar')) return;

    items.remove('avatar');
    items.add('avatar', ArmoryListAvatar.component({ user, main, discussion: this.attrs.discussion }), 100);
  });

  // Enhance [item=…] links in posts with the item name/quality/icon + a tooltip.
  extend(CommentPost.prototype, 'oncreate', function (this: any) {
    processWowItems(this.element);
  });
  extend(CommentPost.prototype, 'onupdate', function (this: any) {
    processWowItems(this.element);
  });

  // Composer toolbar button: search WoW items by name and insert an [item=ID] link.
  extend(TextEditor.prototype, 'toolbarItems', function (this: any, items: any) {
    if (!app.forum.attribute('armory.configured')) return;
    items.add(
      'wowItem',
      Button.component({
        icon: 'fab fa-battle-net',
        className: 'Button Button--icon',
        title: trans('item_link_button'),
        onclick: () => {
          const editor = this.attrs.composer?.editor;
          app.modal.show(() => import('./components/ItemSearchModal'), { onpick: (tag: string) => editor?.insertAtCursor(tag) });
        },
      })
    );
  });
});
