<?php

namespace GeminiLabs\SiteReviews\Modules\Html;

use GeminiLabs\SiteReviews\Contracts\BuilderContract;
use GeminiLabs\SiteReviews\Modules\Sanitizer;
use GeminiLabs\SiteReviews\Review;

class MetaboxField extends Field
{
    public Review $review;

    public function __construct(array $args = [])
    {
        $this->review = glsr_get_review(get_the_ID()); // get the cached review
        parent::__construct($args);
    }

    public function builder(): BuilderContract
    {
        return glsr(MetaboxBuilder::class);
    }

    public function buildField(): string
    {
        if ($this->is_raw) { // only build the field element
            return $this->builder()->build($this->tag(), $this->toArray());
        }
        return glsr(Template::class)->build('partials/editor/metabox-field', [
            'context' => [
                'class' => $this->classAttrField(),
                'field' => $this->buildFieldElement(),
                'field_name' => $this->original_name,
                'field_type' => $this->original_type,
                'label' => $this->buildFieldLabel(),
            ],
            'field' => $this,
            'review' => $this->review,
        ]);
    }

    public function buildFieldElement(): string
    {
        return $this->fieldElement()->build([
            'class' => 'glsr-metabox__value',
            'label' => '', // don't build the field label here
        ]);
    }

    public function location(): string
    {
        return 'metabox';
    }

    protected function classAttrField(): string
    {
        $type = $this->isChoiceField() ? 'choice' : $this->original_type;
        return glsr(Sanitizer::class)->sanitizeAttrClass(
            "glsr-metabox__field glsr-field-{$type}"
        );
    }
}
