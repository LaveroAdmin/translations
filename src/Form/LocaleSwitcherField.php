<?php

namespace LaveroAdmin\Admin\Translations\Form;

use LaveroAdmin\Admin\Form\Field;

class LocaleSwitcherField extends Field
{
    public const COLUMN_NAME = '__lavero_translatable_switcher';

    protected FormTranslatableManager $manager;

    protected string $mountTarget = '';

    protected $view = 'lavero-admin-translations::form.switcher';

    public function __construct(FormTranslatableManager $manager)
    {
        parent::__construct(self::COLUMN_NAME, ['']);
        $this->manager = $manager;
    }

    public function setMountTarget(string $target): self
    {
        $this->mountTarget = $target;

        return $this;
    }

    public function render()
    {
        if (!$this->shouldRender()) {
            return '';
        }

        FormTranslatableManager::ensureAssetsInjected();

        $payload = $this->manager->buildSwitcherPayload();
        $mountTarget = $this->mountTarget;
        if ($mountTarget === '' && $this->form !== null) {
            $hasTabs = $this->form->getTab() !== null && !$this->form->getTab()->isEmpty();
            $hasRows = $this->form->builder()->hasRows();
            $hasMultiCols = $this->form->getLayout()->columns()->count() > 1;
            if ($hasTabs || $hasRows || $hasMultiCols) {
                $mountTarget = 'card-body-top';
            }
        }
        $payload['mountTarget'] = $mountTarget;

        return view($this->view, $payload)->render();
    }
}
