import Extend from 'flarum/common/extenders';

// Code-split: each page is its own chunk, fetched the first time someone
// opens it, so the character sheet never rides along on every other page.
export default [
  new Extend.Routes()
    .add('armory', '/armory', () => import('./components/ArmoryPage'))
    .add('armory.guildpage', '/guild', () => import('./components/GuildPage'))
    .add('armory.guildpage.member', '/guild/:realm/:name', () => import('./components/GuildPage'))
    .add('armory.crafting.page', '/crafting', () => import('./components/CraftingPage')),
];
