<?php namespace NiaInteractive\Directory\Components;

use Cms\Classes\ComponentBase;
use NiaInteractive\Directory\Models\Entry;

class DirectoryEntry extends ComponentBase
{
    public function componentDetails()
    {
        return [
            'name'        => 'Directory Entry',
            'description' => 'Shows one entry with its alternatives and what it replaces.',
        ];
    }

    public function defineProperties()
    {
        return [
            'slug' => [
                'title'       => 'Entry slug',
                'description' => 'Leave blank to take the slug from the page URL.',
                'type'        => 'string',
                'default'     => '',
            ],
        ];
    }

    public function onRun()
    {
        $slug  = trim((string) $this->property('slug')) ?: $this->param('slug');
        $entry = Entry::published()->where('slug', $slug)->first();

        if (!$entry) {
            /*
             * run('404') is the only path that renders the theme's /404 page, sets the 404
             * status and writes the RequestLog entry. Throwing abort(404) here bypasses all
             * three: System\Classes\ErrorHandler::handleCustomError() renders the theme's
             * /error page instead, and returns null when app.debug is on, so a mistyped URL
             * shows a stack trace. runComponents() returns whatever onRun() returns, so the
             * response passes straight through to the CMS.
             */
            return $this->controller->run('404');
        }

        $this->page['pageTitle']    = $entry->name;
        $this->page['entry']        = $entry;
        $this->page['alternatives'] = $entry->alternatives()->get();
        $this->page['replaced']     = $entry->replacedEntries()->get();
        $this->page['isStale']      = $entry->isStale();
    }
}
