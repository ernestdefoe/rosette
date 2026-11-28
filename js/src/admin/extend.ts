import app from 'flarum/admin/app';
import Extend from 'flarum/common/extenders';

const EXT = 'ernestdefoe-rosette';
const t = (key: string) => app.translator.trans(`${EXT}.admin.${key}`, {}, true);

export default [
  new Extend.Admin()
    .setting(() => ({ setting: `${EXT}.show_nav`, type: 'boolean', label: t('show_nav'), help: t('show_nav_help') }), 100)
    .permission(() => ({ icon: 'fas fa-award', label: t('permissions.view'), permission: 'rosette.view', allowGuest: true }), 'view', 90)
    .permission(() => ({ icon: 'fas fa-plus', label: t('permissions.enter'), permission: 'rosette.enter' }), 'reply', 90)
    .permission(() => ({ icon: 'fas fa-star', label: t('permissions.rate'), permission: 'rosette.rate' }), 'reply', 89)
    .permission(() => ({ icon: 'fas fa-award', label: t('permissions.run'), permission: 'rosette.run' }), 'start', 90)
    .permission(() => ({ icon: 'fas fa-gavel', label: t('permissions.manage'), permission: 'rosette.manage' }), 'moderate', 90)
    .permission(() => ({ icon: 'fas fa-gift', label: t('permissions.prizes'), permission: 'rosette.prizes' }), 'moderate', 89),
];
