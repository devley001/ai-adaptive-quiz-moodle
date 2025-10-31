# AI Adaptive Quiz - Moodle Block (block_aiquizgen)

Drop the `block_aiquizgen` folder into `moodle/blocks/` or upload the zip file via Site administration -> Plugins -> Install plugins.

IMPORTANT: This plugin reads the OpenAI API key from a `.env` file located in the Moodle root. Create a `.env` file in your Moodle root with this content (do NOT commit or share your real key):

    OPENAI_API_KEY=sk-proj-your-real-key-here

If the `.env` file is missing, the block will fall back to seeded sample questions (db/upgrade.php).

This plugin is test-ready but not production hardened. Review and secure before production use.
