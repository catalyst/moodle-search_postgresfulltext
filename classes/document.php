<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

/**
 * Document representation.
 *
 * @package    search_postgresfulltext
 * @copyright  2017 Catalyst IT
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace search_postgresfulltext;

defined('MOODLE_INTERNAL') || die();


require_once($CFG->libdir.'/filelib.php');

/**
 * Represents a document to index.
 *
 * @copyright  2017 Catalyst IT
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class document extends \core_search\document {

    /**
     * @var config stdClass
     */
    private $config = null;

    /**
     * Constructor
     *
     * @param integer $itemid
     * @param string $componentname
     * @param integer $areaname
     */
    public function __construct($itemid, $componentname, $areaname) {
        parent::__construct($itemid, $componentname, $areaname);
        $this->config = get_config('search_postgresfulltext');
    }

    /**
     * Overwritten to use markdown format as we use markdown for highlighting.
     *
     * @return int
     */
    protected function get_text_format() {
        return FORMAT_HTML;
    }

    /**
     * Formats a text string coming from the search engine.
     *
     * @param  string $text Text to format
     * @return string HTML text to be renderer
     */
    protected function format_text($text) {
        // Since we allow output for highlighting, we need to encode html entities.
        // This ensures plaintext html chars don't become valid html.
        $out = s($text);

        $startcount = 0;
        $endcount = 0;

        // Remove end/start pairs that span a few common seperation characters. Allows us to highlight phrases instead of words.
        $regex = '|'.engine::HIGHLIGHT_END.'([ .,-]{0,3})'.engine::HIGHLIGHT_START.'|';
        $out = preg_replace($regex, '$1', $out);

        // Now replace our start and end highlight markers.
        $out = str_replace(engine::HIGHLIGHT_START, '<span class="highlight">', $out, $startcount);
        $out = str_replace(engine::HIGHLIGHT_END, '</span>', $out, $endcount);

        // This makes sure any highlight tags are balanced, incase truncation or the highlight text contained our markers.
        while ($startcount > $endcount) {
            $out .= '</span>';
            $endcount++;
        }
        while ($startcount < $endcount) {
            $out = '<span class="highlight">' . $out;
            $endcount++;
        }

        return parent::format_text($out);
    }


    /**
     * Export the data for the given file in relation to this document.
     *
     * @param \stored_file $file The stored file we are talking about.
     * @return array
     */
    public function export_file_for_engine($file) {
        $data = array();
        // Going to append the fileid to give it a unique id.
        $data['docid'] = $this->data['id'];
        $data['fileid'] = $file->get_id();
        $data['filecontenthash'] = $file->get_contenthash();
        $data['title'] = $file->get_filename();
        $data['modified'] = $file->get_timemodified();
        $data['text'] = $this->extract_text_from_file($file);

        return $data;
    }

    /**
     * Extract text from a file using Apache Tika
     *
     * @param \stored_file $storedfile
     * @return string|bool
     */
    private function extract_text_from_file($storedfile) {
        if (empty($this->config->tikaurl) || !$this->config->fileindexing) {
            return false;
        }

        // Ignore security restrictions, as this URL is configured by an administrator so must be
        // trusted (and we don't necessarily want to change security settings to allow any old
        // user to set up requests to port 9998, etc).
        $curl = new \Curl(['ignoresecurity' => true]);

        switch ($this->config->tikaupload) {
            case 'post':
                // This POST is the same as earlier behaviour of this plugin, and takes advantage
                // of the post function supporting stored file objects. It does not work on a
                // default Tika installation (at webserver root).
                $url = $this->config->tikaurl . '/tika/form';
                $text = $curl->post($url, ['upload' => $storedfile]);
                break;

            case 'put':
                // The PUT approach works with a default Tika installation such as the apache/tika
                // Docker image, and is the recommended method for extracting text from files.

                // Get the file locally. This may be a bit inefficient but guarantees it will work
                // regardless of how the file is stored; the put function only works with file paths.
                $temppath = make_request_directory() . '/tika_upload';
                $storedfile->copy_content_to($temppath);
                // PUT to Tika.
                $url = $this->config->tikaurl . '/tika';
                $text = $curl->put($url, ['file' => $temppath]);
                // Delete file now so it doesn't waste disk until the request directory is cleaned up.
                unlink($temppath);
                break;
        }

        // Show helpful error message in log if the request fails. This could be because we were
        // unable to connect to Tika, or Tika was unable to process the file.
        if (($curl->info['http_code'] ?? 0) != 200) {
            echo 'Could not extract text from file ' . $storedfile->get_id() .
                ' (' . $storedfile->get_filename() . '), skipping. Error code ' .
                ($curl->info['http_code'] ?? 'NOREQUEST') . ": " . $curl->error . ' ' . $curl->errno . "\n";
            return false;
        }

        return $text;
    }
}
