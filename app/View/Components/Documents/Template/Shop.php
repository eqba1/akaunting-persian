<?php

namespace App\View\Components\Documents\Template;

use App\Abstracts\View\Components\Documents\Template as Component;

class Shop extends Component
{
    protected function getLogo($logo)
    {
        // This header identifies the seller, never the customer's optional logo.
        $media = \App\Models\Common\Media::find(setting('company.logo'));
        $source = $media && $media->fileExists()
            ? $media->contents()
            : file_get_contents(public_path('img/company.png'));

        return 'data:image/png;base64,' . base64_encode((string) \Image::make($source)->encode('png'));
    }

    /**
     * Get the view / contents that represent the component.
     *
     * @return \Illuminate\Contracts\View\View|string
     */
    public function render()
    {
        return view('components.documents.template.shop');
    }
}
