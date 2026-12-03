import app from 'flarum/forum/app';
import FormModal, { type IFormModalAttrs } from 'flarum/common/components/FormModal';
import Button from 'flarum/common/components/Button';
import Form from 'flarum/common/components/Form';
import Stream from 'flarum/common/utils/Stream';
import extractText from 'flarum/common/utils/extractText';

const trans = (k: string) => app.translator.trans('ernestdefoe-armory.forum.set_password.' + k);

/**
 * Required step for members who signed up through Battle.net: choose a
 * password so they can still sign in if Battle.net sign-in is ever turned off.
 * It can't be dismissed; "Log out" is the only other way out.
 */
export default class SetPasswordModal extends FormModal<IFormModalAttrs> {
  static readonly isDismissibleViaCloseButton: boolean = false;
  static readonly isDismissibleViaEscKey: boolean = false;
  static readonly isDismissibleViaBackdropClick: boolean = false;

  password = Stream('');
  confirmation = Stream('');

  className() {
    return 'ArmorySetPasswordModal Modal--small';
  }

  title() {
    return trans('title');
  }

  content() {
    return (
      <div className="Modal-body">
        <Form className="Form--centered">
          <p className="helpText">{trans('text')}</p>
          <div className="Form-group">
            <input
              className="FormControl"
              type="password"
              name="password"
              autocomplete="new-password"
              placeholder={extractText(trans('password'))}
              aria-label={extractText(trans('password'))}
              bidi={this.password}
              disabled={this.loading}
            />
          </div>
          <div className="Form-group">
            <input
              className="FormControl"
              type="password"
              name="password_confirmation"
              autocomplete="new-password"
              placeholder={extractText(trans('confirm'))}
              aria-label={extractText(trans('confirm'))}
              bidi={this.confirmation}
              disabled={this.loading}
            />
          </div>
          <p className="helpText ArmorySetPasswordModal-after">{trans('after')}</p>
          <div className="Form-group Form-controls">
            <Button className="Button Button--primary Button--block" type="submit" loading={this.loading}>
              {trans('submit')}
            </Button>
          </div>
          <div className="Form-group ArmorySetPasswordModal-logout">
            <Button className="Button Button--link" type="button" onclick={() => app.session.logout()}>
              {trans('log_out')}
            </Button>
          </div>
        </Form>
      </div>
    );
  }

  onsubmit(e: SubmitEvent) {
    e.preventDefault();
    this.loading = true;
    this.alertAttrs = null;

    app
      .request({
        method: 'POST',
        url: app.forum.attribute('apiUrl') + '/armory/password',
        body: { password: this.password(), password_confirmation: this.confirmation() },
        errorHandler: this.onerror.bind(this),
      })
      .then(() => {
        app.forum.pushAttributes({ armoryNeedsPassword: false });
        this.hide();
        app.alerts.show({ type: 'success' }, trans('saved'));
      }, this.loaded.bind(this));
  }
}
