import app from 'flarum/admin/app';
import Extend from 'flarum/common/extenders';

import RecruitingPicker from './components/RecruitingPicker';

// Mithril is global in Flarum; declared for type-checking only.
declare const m: any;

// Flarum 2 registers admin settings declaratively via the Admin extender —
// `app.extensionData.for()` (the Flarum 1 way) no longer exists.
export const extend = [
  new Extend.Admin()
    .setting(() => ({
      setting: 'armory.client_id',
      type: 'text',
      label: app.translator.trans('ernestdefoe-armory.admin.client_id'),
      help: app.translator.trans('ernestdefoe-armory.admin.client_help'),
    }))
    .setting(() => ({
      setting: 'armory.client_secret',
      type: 'text',
      label: app.translator.trans('ernestdefoe-armory.admin.client_secret'),
    }))
    .setting(() => ({
      setting: 'armory.game',
      type: 'select',
      options: {
        retail: app.translator.trans('ernestdefoe-armory.admin.game_retail'),
        forever: app.translator.trans('ernestdefoe-armory.admin.game_forever'),
      },
      default: 'retail',
      label: app.translator.trans('ernestdefoe-armory.admin.game'),
      help: app.translator.trans('ernestdefoe-armory.admin.game_help'),
    }))
    .setting(() => ({
      setting: 'armory.region',
      type: 'select',
      options: {
        us: app.translator.trans('ernestdefoe-armory.admin.region_us'),
        eu: app.translator.trans('ernestdefoe-armory.admin.region_eu'),
        kr: app.translator.trans('ernestdefoe-armory.admin.region_kr'),
        tw: app.translator.trans('ernestdefoe-armory.admin.region_tw'),
      },
      default: 'us',
      label: app.translator.trans('ernestdefoe-armory.admin.region'),
      help: app.translator.trans('ernestdefoe-armory.admin.region_help'),
    }))
    .setting(() => ({
      setting: 'armory.guild_realm',
      type: 'text',
      label: app.translator.trans('ernestdefoe-armory.admin.guild_realm'),
      help: app.translator.trans('ernestdefoe-armory.admin.guild_help'),
    }))
    .setting(() => ({
      setting: 'armory.guild_name',
      type: 'text',
      label: app.translator.trans('ernestdefoe-armory.admin.guild_name'),
      help: app.translator.trans('ernestdefoe-armory.admin.guild_name_help'),
    }))
    .setting(() => ({
      setting: 'armory.bnet_only',
      type: 'boolean',
      label: app.translator.trans('ernestdefoe-armory.admin.bnet_only_label'),
      help: app.translator.trans('ernestdefoe-armory.admin.bnet_only_help'),
    }))
    .setting(() => ({
      setting: 'armory.require_password',
      type: 'boolean',
      label: app.translator.trans('ernestdefoe-armory.admin.require_password_label'),
      help: app.translator.trans('ernestdefoe-armory.admin.require_password_help'),
    }))
    .setting(() => ({
      setting: 'armory.briefing_enabled',
      type: 'boolean',
      label: app.translator.trans('ernestdefoe-armory.admin.briefing_label'),
      help: app.translator.trans('ernestdefoe-armory.admin.briefing_help'),
    }))
    .setting(() => ({
      setting: 'armory.briefing_tag_slug',
      type: 'text',
      label: app.translator.trans('ernestdefoe-armory.admin.briefing_tag_label'),
      help: app.translator.trans('ernestdefoe-armory.admin.briefing_tag_help'),
    }))
    .setting(() => ({
      setting: 'armory.briefing_pin',
      type: 'boolean',
      default: true,
      label: app.translator.trans('ernestdefoe-armory.admin.briefing_pin_label'),
    }))
    .setting(() => ({
      setting: 'armory.calendar_sync_enabled',
      type: 'boolean',
      label: app.translator.trans('ernestdefoe-armory.admin.calendar_sync_label'),
      help: app.translator.trans('ernestdefoe-armory.admin.calendar_sync_help'),
    }))
    .setting(() => ({
      setting: 'armory.wcl_enabled',
      type: 'boolean',
      label: app.translator.trans('ernestdefoe-armory.admin.wcl_label'),
      help: app.translator.trans('ernestdefoe-armory.admin.wcl_help'),
    }))
    .setting(() => ({
      setting: 'armory.wcl_client_id',
      type: 'text',
      label: app.translator.trans('ernestdefoe-armory.admin.wcl_client_id_label'),
      help: app.translator.trans('ernestdefoe-armory.admin.wcl_client_id_help'),
    }))
    .setting(() => ({
      setting: 'armory.wcl_client_secret',
      type: 'text',
      label: app.translator.trans('ernestdefoe-armory.admin.wcl_client_secret_label'),
    }))
    .setting(() => ({
      setting: 'armory.recap_tag_slug',
      type: 'text',
      label: app.translator.trans('ernestdefoe-armory.admin.recap_tag_label'),
      help: app.translator.trans('ernestdefoe-armory.admin.recap_tag_help'),
    }))
    .setting(() => ({
      setting: 'armory.news_enabled',
      type: 'boolean',
      label: app.translator.trans('ernestdefoe-armory.admin.news_label'),
      help: app.translator.trans('ernestdefoe-armory.admin.news_help'),
    }))
    .setting(() => ({
      setting: 'armory.news_tag_slug',
      type: 'text',
      label: app.translator.trans('ernestdefoe-armory.admin.news_tag_label'),
      help: app.translator.trans('ernestdefoe-armory.admin.news_tag_help'),
    }))
    .setting(() => ({
      setting: 'armory.patchnotes_enabled',
      type: 'boolean',
      label: app.translator.trans('ernestdefoe-armory.admin.patchnotes_label'),
      help: app.translator.trans('ernestdefoe-armory.admin.patchnotes_help'),
    }))
    .setting(() => ({
      setting: 'armory.patchnotes_tag_slug',
      type: 'text',
      label: app.translator.trans('ernestdefoe-armory.admin.patchnotes_tag_label'),
      help: app.translator.trans('ernestdefoe-armory.admin.patchnotes_tag_help'),
    }))
    .setting(() => ({
      setting: 'armory.strategy_enabled',
      type: 'boolean',
      label: app.translator.trans('ernestdefoe-armory.admin.strategy_label'),
      help: app.translator.trans('ernestdefoe-armory.admin.strategy_help'),
    }))
    .setting(() => ({
      setting: 'armory.strategy_tag_slug',
      type: 'text',
      label: app.translator.trans('ernestdefoe-armory.admin.strategy_tag_label'),
      help: app.translator.trans('ernestdefoe-armory.admin.strategy_tag_help'),
    }))
    // Custom control: checkbox per class with the official Blizzard icon +
    // per-class note. customSetting (NOT setting — that one is invoked at boot
    // expecting a descriptor) defers the call to the page render, where `this`
    // is the admin page and this.setting() yields the bidirectional stream
    // with the page's own dirty tracking.
    .customSetting(function (this: any) {
      return m(RecruitingPicker, { stream: this.setting('armory.recruiting') });
    }),
];
